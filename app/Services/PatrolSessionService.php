<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Jobs\SendDailyWhatsAppReport;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolSession;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Support\Tenancy\TenantContext;
use App\Support\Weekday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sesi ronda: satu baris per malam per perumahan (PRD F-04).
 *
 * - Tanggal sesi = tanggal malam dimulainya ronda. Sebelum jam batas (bawaan 12.00)
 *   masih dihitung malam sebelumnya, jadi input lewat tengah malam tidak pindah tanggal.
 * - Akun kelompok hanya bisa membuka sesi pada hari tugasnya.
 * - Satu sesi per malam: anggota lain di kelompok yang sama melanjutkan sesi yang sama.
 */
class PatrolSessionService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Tanggal malam ronda untuk suatu waktu (bawaan: sekarang), menurut jam perumahan.
     */
    public function nightDate(?CarbonInterface $now = null): CarbonImmutable
    {
        $local = CarbonImmutable::instance($now ?? now())->setTimezone($this->context->require()->timezone);

        if ($local->hour < (int) config('guyub.patrol.cutoff_hour')) {
            $local = $local->subDay();
        }

        return $local->startOfDay();
    }

    /**
     * Catatan pagi hari untuk kelompok yang belum bisa mulai: sebelum jam batas aplikasi masih
     * menghitung malam sebelumnya, sehingga kelompok malam ini mengira datanya salah. Null di luar
     * jam itu. Tidak menyebut kelompok lain (halaman petugas tidak membuka data kelompok lain).
     */
    public function morningNote(PatrolGroup $group, ?CarbonInterface $now = null): ?string
    {
        $local = CarbonImmutable::instance($now ?? now())->setTimezone($this->context->require()->timezone);
        $cutoff = (int) config('guyub.patrol.cutoff_hour');

        if ($local->hour >= $cutoff) {
            return null;
        }

        $hour = sprintf('%02d.00', $cutoff);
        $night = $local->subDay();
        $note = sprintf('Sebelum pukul %s masih dihitung ronda malam %s %s.', $hour, Weekday::label($night->dayOfWeek), $night->format('d/m'));

        if ($group->weekday === $local->dayOfWeek) {
            $note .= sprintf(
                ' %s bisa mulai ronda malam %s %s setelah pukul %s.',
                $group->display_name,
                Weekday::label($local->dayOfWeek),
                $local->format('d/m'),
                $hour,
            );
        }

        return $note;
    }

    /**
     * Sesi (atau catatan "tidak ada sesi") yang menempati suatu malam, bila ada.
     */
    public function sessionOn(CarbonInterface $night): ?PatrolSession
    {
        return PatrolSession::query()->whereDate('date', $night->toDateString())->first();
    }

    /**
     * Alasan kelompok ini tidak bisa membuka / melanjutkan sesi malam itu; null bila bisa.
     */
    public function blockedReason(PatrolGroup $group, CarbonInterface $night, ?PatrolSession $existing = null): ?string
    {
        $existing ??= $this->sessionOn($night);

        if ($existing !== null) {
            return match (true) {
                $existing->status === PatrolSessionStatus::NoSession => 'Malam ini sudah dicatat tidak ada ronda oleh pengurus.',
                $existing->patrol_group_id !== $group->getKey() => 'Sesi ronda malam ini dipegang kelompok lain.',
                default => null,
            };
        }

        if (! $this->scheduleCovers($group, $night)) {
            return 'Jadwal kelompok ini tidak berlaku untuk malam ini.';
        }

        if ($group->weekday !== $night->dayOfWeek) {
            return sprintf(
                'Malam ini (%s) bukan jadwal %s. Jadwalnya setiap %s malam.',
                Weekday::label($night->dayOfWeek),
                $group->display_name,
                Weekday::label($group->weekday),
            );
        }

        return null;
    }

    /**
     * Buka sesi malam ini untuk kelompok, atau lanjutkan sesi yang sudah dibuka anggota lain.
     *
     * @throws ValidationException bila bukan hari tugasnya atau malam itu sudah ditempati
     */
    public function openFor(PatrolGroup $group, ?CarbonInterface $now = null): PatrolSession
    {
        $night = $this->nightDate($now);
        $existing = $this->sessionOn($night);
        $reason = $this->blockedReason($group, $night, $existing);

        if ($reason !== null) {
            throw ValidationException::withMessages(['session' => $reason]);
        }

        if ($existing !== null) {
            return $existing;
        }

        try {
            return PatrolSession::query()->create([
                'date' => $night->toDateString(),
                'patrol_group_id' => $group->getKey(),
                'status' => PatrolSessionStatus::Open,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua HP membuka bersamaan: yang kalah cepat memakai sesi yang sudah terbentuk.
            return $this->openFor($group, $now);
        }
    }

    /**
     * Sesi pengganti (tukar jadwal, PRD F-03): pengurus membuka sesi malam ini untuk kelompok
     * yang bukan jadwalnya. Kelompok itu lalu mengisi seperti biasa, mulai dari daftar hadir.
     * Hanya bila malam ini belum punya sesi maupun catatan "tidak ada sesi".
     *
     * @throws ValidationException
     */
    public function openSubstitute(PatrolGroup $group, ?CarbonInterface $now = null): PatrolSession
    {
        $night = $this->nightDate($now);

        if (! $this->scheduleCovers($group, $night)) {
            throw ValidationException::withMessages(['group_id' => 'Kelompok ini tidak ada di jadwal ronda yang berlaku malam ini.']);
        }

        return $this->occupy($night, 'group_id', [
            'patrol_group_id' => $group->getKey(),
            'status' => PatrolSessionStatus::Open,
        ]);
    }

    /**
     * Catat "Tidak ada sesi" untuk suatu malam beserta alasannya (PRD F-04). Kewajiban rumah
     * tetap berjalan: baris ini hanya keterangan, tidak menyentuh saldo maupun kas.
     * Berlaku untuk malam ini atau malam yang sudah lewat, sejak tanggal mulai pakai.
     *
     * @throws ValidationException
     */
    public function markNoSession(CarbonInterface|string $date, string $reason, ?CarbonInterface $now = null): PatrolSession
    {
        $night = CarbonImmutable::parse($date)->startOfDay();
        $reason = trim($reason);
        $goLive = $this->context->require()->go_live_date;

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan kenapa malam itu tidak ada ronda.']);
        }

        if ($night->toDateString() > $this->nightDate($now)->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Malam itu belum tiba.']);
        }

        if ($goLive !== null && $night->toDateString() < $goLive->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Tanggal itu sebelum aplikasi mulai dipakai.']);
        }

        return $this->occupy($night, 'date', [
            'patrol_group_id' => null,
            'status' => PatrolSessionStatus::NoSession,
            'no_session_reason' => $reason,
        ]);
    }

    /**
     * Malam (paling lama $days hari ke belakang, sejak tanggal mulai pakai) yang sudah lewat
     * tanpa sesi maupun keterangan. Malam ini tidak termasuk: ia masih bisa dimulai.
     *
     * @return list<string> tanggal "YYYY-MM-DD", terbaru dulu
     */
    public function missedNights(int $days = 30, ?CarbonInterface $now = null): array
    {
        $tonight = $this->nightDate($now);
        $from = $tonight->subDays($days);
        $goLive = $this->context->require()->go_live_date;

        // Tanggal mulai pakai belum diatur: pembukuan belum berjalan, jadi belum ada malam yang terlewat.
        if ($goLive === null) {
            return [];
        }

        if ($goLive->toDateString() > $from->toDateString()) {
            $from = CarbonImmutable::parse($goLive->toDateString());
        }

        $taken = PatrolSession::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<', $tonight->toDateString())
            ->pluck('date')
            ->map(fn (CarbonInterface $date) => $date->toDateString())
            ->flip();

        $missed = [];

        for ($night = $tonight->subDay(); $night->toDateString() >= $from->toDateString(); $night = $night->subDay()) {
            if (! $taken->has($night->toDateString())) {
                $missed[] = $night->toDateString();
            }
        }

        return $missed;
    }

    /**
     * Kelompok ini ada di periode jadwal yang aktif dan mencakup malam itu.
     */
    public function scheduleCovers(PatrolGroup $group, CarbonInterface $night): bool
    {
        $period = $group->period;
        $date = $night->toDateString();

        return $period->is_active && $period->starts_on->toDateString() <= $date && $period->ends_on->toDateString() >= $date;
    }

    /**
     * Tempati suatu malam dengan satu baris sesi; ditolak bila malam itu sudah terisi.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private function occupy(CarbonInterface $night, string $errorKey, array $attributes): PatrolSession
    {
        $taken = fn (PatrolSession $existing) => ValidationException::withMessages([$errorKey => $existing->status === PatrolSessionStatus::NoSession
            ? 'Malam itu sudah dicatat tidak ada ronda.'
            : 'Malam itu sudah punya sesi ronda'.($existing->group ? " ({$existing->group->display_name})." : '.')]);

        $existing = $this->sessionOn($night);

        if ($existing !== null) {
            throw $taken($existing);
        }

        try {
            return PatrolSession::query()->create(['date' => $night->toDateString(), ...$attributes]);
        } catch (UniqueConstraintViolationException) {
            // Kalah cepat dari petugas atau pengurus lain yang baru saja menempati malam itu.
            throw $taken($this->sessionOn($night));
        }
    }

    /**
     * Jumlah rumah berpenghuni pada malam sesi yang belum punya catatan (termasuk catatan 0).
     */
    public function uncheckedCount(PatrolSession $session): int
    {
        return Occupancy::query()
            ->activeOn($session->date->toDateString())
            ->whereNotIn('house_id', Contribution::query()->where('patrol_session_id', $session->getKey())->select('house_id'))
            ->distinct()
            ->count('house_id');
    }

    /**
     * Serahkan laporan sesi ke bendahara (PRD F-05). Hanya bisa setelah semua rumah
     * berpenghuni tercatat. Aman dipanggil ulang: sesi yang sudah diserahkan dikembalikan apa adanya.
     *
     * @throws ValidationException
     */
    public function submit(PatrolSession $session): PatrolSession
    {
        $newlySubmitted = false;

        $session = DB::transaction(function () use ($session, &$newlySubmitted): PatrolSession {
            $session = PatrolSession::query()->lockForUpdate()->findOrFail($session->getKey());

            if (in_array($session->status, [PatrolSessionStatus::Submitted, PatrolSessionStatus::Confirmed], true)) {
                return $session;
            }

            if ($session->status !== PatrolSessionStatus::Open) {
                throw ValidationException::withMessages(['session' => 'Malam ini dicatat tidak ada ronda.']);
            }

            if (! $session->attendees()->exists()) {
                throw ValidationException::withMessages(['session' => 'Daftar petugas hadir belum diisi.']);
            }

            $unchecked = $this->uncheckedCount($session);

            if ($unchecked > 0) {
                throw ValidationException::withMessages(['session' => "Masih {$unchecked} rumah belum dicek."]);
            }

            $session->update([
                'status' => PatrolSessionStatus::Submitted,
                'submitted_at' => now(),
                'recorded_total' => (int) Contribution::query()->where('patrol_session_id', $session->getKey())->sum('amount'),
            ]);
            $newlySubmitted = true;

            return $session;
        });

        if ($newlySubmitted) {
            $this->queueWhatsAppReport($session);
        }

        return $session;
    }

    /**
     * Laporan harian otomatis ke grup WA (PRD F-15b) bila gateway diatur. Serah terima tidak boleh
     * gagal karena WA: masalah antrean atau gateway hanya dicatat, tombol kirim manual tetap ada.
     */
    private function queueWhatsAppReport(PatrolSession $session): void
    {
        $tenant = $this->context->require();

        if (! app(WhatsAppGateway::class)->isConfigured($tenant)) {
            return;
        }

        try {
            SendDailyWhatsAppReport::dispatch($tenant->getKey(), $session->getKey());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Bendahara mencocokkan uang fisik dengan catatan petugas, lalu mengunci sesi (PRD F-05).
     *
     * - Hanya sesi yang sudah diserahkan petugas yang bisa dikonfirmasi.
     * - Selisih = uang diterima − catatan; bila tidak nol, keterangannya wajib.
     * - Kas bertambah sebesar uang yang benar-benar diterima, lewat satu transaksi per sesi.
     *   Uang diterima 0 tidak membuat transaksi (nominal kas selalu > 0).
     * - Kiriman ulang dengan isi yang sama (klik ganda) tidak mengubah apa pun. Isi yang
     *   berbeda ditolak: sesi sudah terkunci dan hanya bisa diubah lewat koreksi (F-10).
     *
     * @throws ValidationException
     */
    public function confirm(PatrolSession $session, int $receivedAmount, ?string $differenceNote, User $treasurer): PatrolSession
    {
        return DB::transaction(function () use ($session, $receivedAmount, $differenceNote, $treasurer): PatrolSession {
            $session = PatrolSession::query()->lockForUpdate()->findOrFail($session->getKey());

            if ($session->status === PatrolSessionStatus::Confirmed) {
                if ($session->received_amount === $receivedAmount) {
                    return $session;
                }

                throw ValidationException::withMessages(['session' => 'Sesi ini sudah dikonfirmasi dan terkunci. Perubahan hanya bisa lewat koreksi.']);
            }

            if ($session->status !== PatrolSessionStatus::Submitted) {
                throw ValidationException::withMessages(['session' => $session->status === PatrolSessionStatus::Open
                    ? 'Laporan malam ini belum diserahkan petugas.'
                    : 'Malam ini dicatat tidak ada ronda.']);
            }

            $recorded = (int) Contribution::query()->where('patrol_session_id', $session->getKey())->sum('amount');
            $difference = $receivedAmount - $recorded;
            $differenceNote = trim((string) $differenceNote);

            if ($difference !== 0 && $differenceNote === '') {
                throw ValidationException::withMessages(['difference_note' => 'Uang yang diterima berbeda dari catatan. Isi keterangan selisihnya.']);
            }

            $deposit = $receivedAmount > 0
                ? CashTransaction::query()->create([
                    'date' => $session->date->toDateString(),
                    'direction' => CashDirection::In,
                    'amount' => $receivedAmount,
                    'kind' => CashKind::PatrolDeposit,
                    'patrol_session_id' => $session->getKey(),
                    'description' => 'Jimpitan '.($session->group?->display_name ?? 'ronda'),
                    'recorded_by' => $treasurer->getKey(),
                ])
                : null;

            $session->update([
                'status' => PatrolSessionStatus::Confirmed,
                'recorded_total' => $recorded,
                'received_amount' => $receivedAmount,
                'difference' => $difference,
                'difference_note' => $difference === 0 ? null : $differenceNote,
                'confirmed_by' => $treasurer->getKey(),
                'confirmed_at' => now(),
                'cash_transaction_id' => $deposit?->getKey(),
            ]);

            return $session;
        });
    }

    /**
     * Simpan siapa saja yang bertugas malam itu. Akun kelompok dipakai bersama,
     * jadi daftar inilah catatan siapa yang hadir.
     *
     * @param  list<int>  $memberIds
     *
     * @throws ValidationException
     */
    public function setAttendance(PatrolSession $session, array $memberIds): void
    {
        if ($session->status !== PatrolSessionStatus::Open) {
            throw ValidationException::withMessages(['members' => 'Laporan malam ini sudah diserahkan, jadi daftar hadir tidak bisa diubah.']);
        }

        $memberIds = array_values(array_unique(array_map(intval(...), $memberIds)));

        if ($memberIds === []) {
            throw ValidationException::withMessages(['members' => 'Centang paling sedikit satu petugas yang hadir.']);
        }

        // Hanya anggota kelompok yang memegang sesi ini.
        $valid = $session->group->members()->whereKey($memberIds)->pluck('id')->all();

        if (count($valid) !== count($memberIds)) {
            throw ValidationException::withMessages(['members' => 'Ada nama yang bukan anggota kelompok ini. Muat ulang halaman lalu coba lagi.']);
        }

        DB::transaction(fn () => $session->attendees()->sync($valid));
    }
}
