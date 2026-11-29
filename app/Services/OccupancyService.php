<?php

namespace App\Services;

use App\Models\BookClosing;
use App\Models\House;
use App\Models\Occupancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan periode penghunian (PRD F-02, §3).
 *
 * - Saldo melekat pada penghuni: saat pindah, periodenya ditutup beserta saldo akhirnya,
 *   dan penghuni baru mulai dari 0.
 * - Periode dalam satu rumah tidak boleh tumpang tindih (tanggal inklusif).
 * - Tanggal yang mengubah kewajiban di bulan yang sudah tutup buku ditolak.
 *
 * Pelanggaran aturan dilempar sebagai ValidationException dengan nama kolom form.
 */
class OccupancyService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Mulai periode baru di rumah yang kosong pada tanggal itu.
     *
     * @param  array{resident_name: string, phone?: ?string, starts_on: string}  $data
     */
    public function start(House $house, array $data): Occupancy
    {
        $startsOn = $this->day($data['starts_on']);

        $this->ensureNotInClosedMonth($startsOn, 'starts_on', 'Tanggal mulai menghuni');
        $this->ensureNoOverlap($house, $startsOn);

        return DB::transaction(function () use ($house, $data, $startsOn): Occupancy {
            $occupancy = Occupancy::query()->create([
                'house_id' => $house->getKey(),
                'resident_name' => $data['resident_name'],
                'phone' => $data['phone'] ?? null,
                'starts_on' => $startsOn->toDateString(),
            ]);

            $this->audit->record('occupancy.started', $occupancy, newValues: [
                'house' => $house->code,
                'resident_name' => $occupancy->resident_name,
                'starts_on' => $startsOn->toDateString(),
            ]);

            // PIN cek rumah milik penghuni lama: dibuat ulang oleh pengurus untuk penghuni baru.
            app(HousePinService::class)->clear($house);

            return $occupancy;
        });
    }

    /**
     * Tutup periode penghuni yang sedang berjalan. Saldo akhirnya tetap atas nama penghuni itu.
     */
    public function close(Occupancy $occupancy, string $endsOn): Occupancy
    {
        $end = $this->day($endsOn);
        $start = $this->day($occupancy->starts_on);

        if ($occupancy->ends_on !== null) {
            throw ValidationException::withMessages(['ends_on' => 'Periode penghuni ini sudah ditutup.']);
        }

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'ends_on' => 'Tanggal keluar tidak boleh sebelum tanggal masuk ('.$start->format('d/m/Y').').',
            ]);
        }

        $this->ensureNotInClosedMonth($end, 'ends_on', 'Tanggal keluar');

        return DB::transaction(function () use ($occupancy, $end): Occupancy {
            $occupancy->update(['ends_on' => $end->toDateString()]);

            $this->audit->record('occupancy.closed', $occupancy, newValues: [
                'resident_name' => $occupancy->resident_name,
                'ends_on' => $end->toDateString(),
            ]);

            return $occupancy;
        });
    }

    /**
     * Ganti penghuni: tutup periode lama, lalu (bila ada) buka periode penghuni baru.
     *
     * @param  array{resident_name: string, phone?: ?string, starts_on: string}|null  $newResident  null = rumah dikosongkan dulu
     * @return array{0: Occupancy, 1: ?Occupancy} [periode lama, periode baru]
     */
    public function replace(Occupancy $current, string $endsOn, ?array $newResident): array
    {
        if ($newResident !== null && $this->day($newResident['starts_on'])->lte($this->day($endsOn))) {
            throw ValidationException::withMessages([
                'starts_on' => 'Penghuni baru paling cepat mulai '.$this->day($endsOn)->addDay()->format('d/m/Y')
                    .', sehari setelah penghuni lama keluar.',
            ]);
        }

        return DB::transaction(function () use ($current, $endsOn, $newResident): array {
            $closed = $this->close($current, $endsOn);
            $started = $newResident === null ? null : $this->start($current->house, $newResident);

            return [$closed, $started];
        });
    }

    /**
     * Ubah nama / nomor HP penghuni. Tanggal dan saldo tidak berubah.
     *
     * @param  array{resident_name: string, phone?: ?string}  $data
     */
    public function updateResident(Occupancy $occupancy, array $data): Occupancy
    {
        $occupancy->update([
            'resident_name' => $data['resident_name'],
            'phone' => $data['phone'] ?? null,
        ]);

        return $occupancy;
    }

    /**
     * Hari terakhir dari bulan terakhir yang sudah tutup buku (null bila belum ada).
     */
    public function lastClosedDay(): ?CarbonImmutable
    {
        $month = BookClosing::query()->max('month');

        return $month === null ? null : CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth()->startOfDay();
    }

    private function ensureNotInClosedMonth(CarbonImmutable $date, string $field, string $label): void
    {
        $lastClosedDay = $this->lastClosedDay();

        if ($lastClosedDay !== null && $date->lte($lastClosedDay)) {
            throw ValidationException::withMessages([
                $field => $label.' jatuh di bulan yang sudah tutup buku. Paling cepat '.$lastClosedDay->addDay()->format('d/m/Y').'.',
            ]);
        }
    }

    private function ensureNoOverlap(House $house, CarbonImmutable $startsOn): void
    {
        // Periode baru selalu terbuka (tanpa tanggal keluar), jadi bertabrakan dengan
        // periode mana pun yang belum berakhir pada tanggal mulainya, atau yang mulai setelahnya.
        $conflict = $house->occupancies()
            ->where(fn ($query) => $query
                ->whereNull('ends_on')
                ->orWhereDate('ends_on', '>=', $startsOn->toDateString())
                ->orWhereDate('starts_on', '>=', $startsOn->toDateString()))
            ->orderBy('starts_on')
            ->first();

        if ($conflict === null) {
            return;
        }

        $until = $conflict->ends_on === null ? 'sekarang' : $conflict->ends_on->format('d/m/Y');

        throw ValidationException::withMessages([
            'starts_on' => "Tanggal itu bertabrakan dengan periode {$conflict->resident_name} ("
                .$conflict->starts_on->format('d/m/Y')."–{$until}).",
        ]);
    }

    private function day(mixed $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
