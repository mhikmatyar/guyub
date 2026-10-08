<?php

namespace App\Services;

use App\Enums\ContributionSource;
use App\Enums\PatrolSessionStatus;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sinkron catatan jimpitan dari HP petugas ke server (PRD F-13, ARCHITECTURE §6).
 *
 * - Satu catatan per (sesi, rumah). Kiriman berikutnya untuk rumah yang sama memperbarui catatan itu.
 * - Aman dikirim ulang: batch yang sama dua kali tidak membuat data dobel.
 * - Last-write-wins: yang menang adalah nilai dengan waktu ubah (`updated_at` dari HP) paling baru,
 *   apa pun urutan tibanya. Waktu yang sama persis diputuskan lewat `client_uuid` supaya hasilnya tetap pasti.
 * - Sesi yang sudah diserahkan (atau dikonfirmasi bendahara) terkunci: seluruh batch ditolak (PRD F-05).
 */
class ContributionSyncService
{
    /** Batas wajar setoran satu rumah dalam satu malam. */
    public const MAX_AMOUNT = 10_000_000;

    public const MAX_ENTRIES = 500;

    public const STATUS_SAVED = 'saved';

    /** Server sudah punya nilai yang lebih baru; kiriman ini diabaikan. */
    public const STATUS_STALE = 'stale';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Alasan sesi tidak bisa menerima catatan lagi; null bila masih bisa.
     */
    public function lockedReason(PatrolSession $session): ?string
    {
        return match ($session->status) {
            PatrolSessionStatus::Submitted => 'Laporan malam ini sudah diserahkan, jadi catatan tidak bisa diubah lagi.',
            PatrolSessionStatus::Confirmed => 'Setoran malam ini sudah dikonfirmasi bendahara, jadi catatan tidak bisa diubah lagi.',
            PatrolSessionStatus::NoSession => 'Malam ini dicatat tidak ada ronda.',
            default => null,
        };
    }

    /**
     * @param  list<mixed>  $entries  tiap isi: {client_uuid, house_id, amount, updated_at}
     * @return array{session: array{id: int, status: string, recorded_total: int}, results: list<array<string, mixed>>}
     */
    public function sync(PatrolSession $session, PatrolGroup $recorder, array $entries): array
    {
        return DB::transaction(function () use ($session, $recorder, $entries): array {
            // Kunci baris sesi: dua HP yang mengirim bersamaan diproses bergantian.
            $session = PatrolSession::query()->lockForUpdate()->findOrFail($session->getKey());

            $date = $session->date->toDateString();
            $houseIds = collect($entries)
                ->map(fn (mixed $entry) => is_array($entry) && is_numeric($entry['house_id'] ?? null) ? (int) $entry['house_id'] : null)
                ->filter()
                ->unique()
                ->values();

            // Penghuni aktif pada malam itu, per rumah. Rumah kosong atau milik perumahan lain tidak ada di sini.
            $occupancies = Occupancy::query()->whereIn('house_id', $houseIds)->activeOn($date)->get()->keyBy('house_id');
            $existing = Contribution::query()->where('patrol_session_id', $session->getKey())->whereIn('house_id', $houseIds)->get()->keyBy('house_id');
            $duesType = DuesType::jimpitan();
            $now = CarbonImmutable::now();

            // Catatan yang sudah memakai client_uuid di batch ini, diambil sekali (bukan satu query per catatan).
            // Dicari tanpa batas perumahan: kolomnya unik untuk seluruh database.
            $uuids = collect($entries)
                ->map(fn (mixed $entry) => is_array($entry) && is_string($entry['client_uuid'] ?? null) && Str::isUuid($entry['client_uuid']) ? $entry['client_uuid'] : null)
                ->filter()
                ->unique()
                ->values();
            $byUuid = Contribution::query()->withoutGlobalScopes()->whereIn('client_uuid', $uuids)->get()
                ->keyBy(fn (Contribution $contribution) => strtolower((string) $contribution->client_uuid));

            $results = [];

            foreach ($entries as $entry) {
                $results[] = $this->apply($entry, $session, $recorder, $duesType, $occupancies, $existing, $byUuid, $now);
            }

            $session->update([
                'recorded_total' => (int) Contribution::query()->where('patrol_session_id', $session->getKey())->sum('amount'),
            ]);

            return [
                'session' => [
                    'id' => $session->id,
                    'status' => $session->status->value,
                    'recorded_total' => $session->recorded_total,
                ],
                'results' => $results,
            ];
        });
    }

    /**
     * @param  Collection<int, Occupancy>  $occupancies
     * @param  Collection<int, Contribution>  $existing
     * @param  Collection<string, Contribution>  $byUuid  catatan per client_uuid (huruf kecil); ikut diperbarui di sini
     * @return array<string, mixed>
     */
    private function apply(
        mixed $entry,
        PatrolSession $session,
        PatrolGroup $recorder,
        DuesType $duesType,
        Collection $occupancies,
        Collection $existing,
        Collection $byUuid,
        CarbonImmutable $now,
    ): array {
        $uuid = is_array($entry) && is_string($entry['client_uuid'] ?? null) ? $entry['client_uuid'] : null;
        $houseId = is_array($entry) && is_numeric($entry['house_id'] ?? null) ? (int) $entry['house_id'] : null;
        $reject = fn (string $message): array => [
            'client_uuid' => $uuid,
            'house_id' => $houseId,
            'status' => self::STATUS_REJECTED,
            'message' => $message,
        ];

        if (! is_array($entry) || $uuid === null || ! Str::isUuid($uuid)) {
            return $reject('Catatan tidak lengkap.');
        }

        $amount = $entry['amount'] ?? null;

        // Hanya bilangan bulat rupiah: bukan teks, bukan pecahan, tidak negatif, tidak melewati batas wajar.
        if (! is_int($amount) && ! (is_string($amount) && ctype_digit($amount) && strlen($amount) <= 10)) {
            return $reject('Nominal harus bilangan bulat rupiah.');
        }

        $amount = (int) $amount;

        if ($amount < 0 || $amount > self::MAX_AMOUNT) {
            return $reject('Nominal harus antara Rp 0 dan Rp 10.000.000.');
        }

        $changedAt = $this->parseTime($entry['updated_at'] ?? null);

        if ($changedAt === null) {
            return $reject('Waktu catatan tidak benar.');
        }

        // Jam HP yang terlalu maju tidak boleh membuat catatannya menang selamanya.
        $changedAt = $changedAt->min($now)->startOfSecond();

        $occupancy = $houseId === null ? null : $occupancies->get($houseId);

        if ($occupancy === null) {
            return $reject('Rumah ini tidak berpenghuni pada malam itu atau tidak ada di perumahan ini.');
        }

        // client_uuid yang sudah pernah dipakai untuk rumah atau sesi lain bukan kiriman ulang yang sah.
        $sameUuid = $byUuid->get(strtolower($uuid));

        if ($sameUuid !== null && ($sameUuid->patrol_session_id !== $session->getKey() || $sameUuid->house_id !== $houseId)) {
            return $reject('Kode catatan sudah dipakai untuk catatan lain.');
        }

        $current = $existing->get($houseId);

        if ($current === null) {
            $current = new Contribution([
                'occupancy_id' => $occupancy->getKey(),
                'house_id' => $houseId,
                'dues_type_id' => $duesType->getKey(),
                'date' => $session->date->toDateString(),
                'amount' => $amount,
                'source' => ContributionSource::Patrol,
                'patrol_session_id' => $session->getKey(),
                'client_uuid' => $uuid,
            ]);
            $current->recordedBy()->associate($recorder);
            $this->saveAt($current, $changedAt, isNew: true);
            $existing->put($houseId, $current);
            $byUuid->put(strtolower($uuid), $current);

            return $this->result($current, $uuid, self::STATUS_SAVED);
        }

        if (! $this->isNewer($changedAt, $uuid, $current)) {
            // Kiriman ulang catatan yang sama = sudah tersimpan; selain itu server punya yang lebih baru.
            return $this->result($current, $uuid, $current->client_uuid === $uuid ? self::STATUS_SAVED : self::STATUS_STALE);
        }

        // Kode lama catatan ini tidak dipakai lagi setelah ditimpa.
        $byUuid->forget(strtolower((string) $current->client_uuid));
        $current->fill(['amount' => $amount, 'client_uuid' => $uuid]);
        $current->recordedBy()->associate($recorder);
        $this->saveAt($current, $changedAt, isNew: false);
        $byUuid->put(strtolower($uuid), $current);

        return $this->result($current, $uuid, self::STATUS_SAVED);
    }

    private function isNewer(CarbonImmutable $changedAt, string $uuid, Contribution $current): bool
    {
        $currentAt = CarbonImmutable::instance($current->updated_at);

        if ($changedAt->equalTo($currentAt)) {
            return strcmp($uuid, (string) $current->client_uuid) > 0;
        }

        return $changedAt->greaterThan($currentAt);
    }

    /**
     * `updated_at` diisi waktu ubah dari HP (bukan waktu tiba di server), sebagai dasar last-write-wins.
     */
    private function saveAt(Contribution $contribution, CarbonImmutable $changedAt, bool $isNew): void
    {
        $contribution->timestamps = false;
        $contribution->updated_at = $changedAt;

        if ($isNew) {
            $contribution->created_at = CarbonImmutable::now();
        }

        $contribution->save();
        $contribution->timestamps = true;
    }

    private function parseTime(mixed $value): ?CarbonImmutable
    {
        // Hanya cap waktu lengkap (ISO 8601); kata seperti "now" atau "tomorrow" tidak diterima.
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Contribution $contribution, string $uuid, string $status): array
    {
        return [
            'client_uuid' => $uuid,
            'house_id' => $contribution->house_id,
            'status' => $status,
            // Nilai yang sekarang berlaku di server untuk rumah ini.
            'amount' => $contribution->amount,
            'updated_at' => CarbonImmutable::instance($contribution->updated_at)->toIso8601String(),
        ];
    }
}
