<?php

namespace App\Services;

use App\Enums\DayStatus;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\Occupancy;
use App\Services\Balance\DayEntry;
use App\Services\Balance\MonthlySummary;
use App\Services\Balance\OccupancyBalance;
use App\Services\Balance\RateSchedule;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Satu-satunya tempat perhitungan saldo iuran penghuni (PRD §3, ARCHITECTURE §2.4).
 *
 *   hari aktif = max(starts_on, tanggal mulai pakai) s.d. min(ends_on, tanggal hitung)
 *   kewajiban  = Σ tarif yang berlaku pada tiap hari aktif
 *   saldo      = saldo awal + total setoran − kewajiban
 *
 * Kewajiban tidak bergantung pada ada/tidaknya sesi ronda, dan tidak disimpan per hari.
 * Kelas ini tidak menyimpan state (aman untuk Octane); tenant aktif selalu dibaca saat dipanggil.
 */
class BalanceService
{
    /**
     * Saldo satu penghuni per akhir hari $asOf.
     */
    public function balance(Occupancy $occupancy, CarbonInterface|string $asOf, ?DuesType $duesType = null): OccupancyBalance
    {
        return $this->balances([$occupancy], $asOf, $duesType)->first();
    }

    /**
     * Saldo banyak penghuni sekaligus (jumlah query tetap, berapa pun jumlah penghuninya).
     *
     * @param  iterable<Occupancy>  $occupancies
     * @return Collection<int, OccupancyBalance> dengan kunci id occupancy
     */
    public function balances(iterable $occupancies, CarbonInterface|string $asOf, ?DuesType $duesType = null): Collection
    {
        $duesType ??= $this->jimpitan();

        return $this->computeBalances(Collection::make($occupancies), $this->day($asOf), $duesType, $this->rateSchedule($duesType));
    }

    /**
     * Buku harian satu penghuni dari $from s.d. $to: kewajiban, setoran, saldo berjalan,
     * dan klasifikasi tiap hari (setor / kosong tertutup saldo / kosong menunggak / tidak aktif).
     *
     * @return list<DayEntry>
     */
    public function dailyLedger(
        Occupancy $occupancy,
        CarbonInterface|string $from,
        CarbonInterface|string $to,
        ?DuesType $duesType = null,
    ): array {
        return $this->dailyLedgers([$occupancy], $from, $to, $duesType)[$occupancy->getKey()];
    }

    /**
     * Buku harian banyak penghuni sekaligus (jumlah query tetap).
     *
     * @param  iterable<Occupancy>  $occupancies
     * @return array<int, list<DayEntry>> dengan kunci id occupancy
     */
    public function dailyLedgers(
        iterable $occupancies,
        CarbonInterface|string $from,
        CarbonInterface|string $to,
        ?DuesType $duesType = null,
    ): array {
        $occupancies = Collection::make($occupancies);
        $from = $this->day($from);
        $to = $this->day($to);
        $duesType ??= $this->jimpitan();
        $schedule = $this->rateSchedule($duesType);

        $before = $this->computeBalances($occupancies, $from->subDay(), $duesType, $schedule);

        // Setoran per penghuni per hari dalam rentang. Catatan bernilai 0 tidak mengubah apa pun.
        $paidByDay = [];

        Contribution::query()
            ->where('dues_type_id', $duesType->getKey())
            ->whereIn('occupancy_id', $occupancies->map->getKey()->all())
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->groupBy('occupancy_id', 'date')
            ->selectRaw('occupancy_id, date, SUM(amount) as total')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$paidByDay): void {
                $paidByDay[$row->occupancy_id][CarbonImmutable::parse($row->date)->toDateString()] = (int) $row->total;
            });

        $ledgers = [];

        foreach ($occupancies as $occupancy) {
            $id = $occupancy->getKey();
            $period = $this->activePeriod($occupancy, $to, $from);
            $running = $before[$id]->balance;
            $days = [];

            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $active = $period !== null && $date->gte($period[0]) && $date->lte($period[1]);
                $obligation = $active ? $schedule->rateOn($date) : 0;
                $paid = $paidByDay[$id][$date->toDateString()] ?? 0;
                $running += $paid - $obligation;

                $days[] = new DayEntry(
                    date: $date,
                    active: $active,
                    obligation: $obligation,
                    contributed: $paid,
                    balanceAfter: $running,
                    status: match (true) {
                        $paid > 0 => DayStatus::Paid,
                        ! $active => DayStatus::Inactive,
                        $running >= 0 => DayStatus::Covered,
                        default => DayStatus::Arrears,
                    },
                );
            }

            $ledgers[$id] = $days;
        }

        return $ledgers;
    }

    /**
     * Ringkasan satu bulan ("YYYY-MM") untuk satu penghuni.
     */
    public function monthlySummary(Occupancy $occupancy, string $month, ?DuesType $duesType = null): MonthlySummary
    {
        return $this->monthlySummaries([$occupancy], $month, $duesType)->first();
    }

    /**
     * Ringkasan satu bulan yang dipotong sampai $upTo (mis. bulan berjalan sampai hari ini):
     * hari sesudahnya belum punya kewajiban, jadi tidak ikut dihitung. Saldo akhirnya = saldo per $upTo.
     * Bila $upTo sudah melewati bulan itu, hasilnya sama dengan monthlySummary().
     */
    public function monthlySummaryUpTo(Occupancy $occupancy, string $month, CarbonInterface|string $upTo, ?DuesType $duesType = null): MonthlySummary
    {
        return $this->monthlySummariesUpTo([$occupancy], $month, $upTo, $duesType)->first();
    }

    /**
     * monthlySummaryUpTo() untuk banyak penghuni sekaligus (jumlah query tetap).
     *
     * @param  iterable<Occupancy>  $occupancies
     * @return Collection<int, MonthlySummary> dengan kunci id occupancy
     */
    public function monthlySummariesUpTo(iterable $occupancies, string $month, CarbonInterface|string $upTo, ?DuesType $duesType = null): Collection
    {
        $limit = $this->day($upTo)->toDateString();

        return $this->monthlySummaries($occupancies, $month, $duesType)->map(function (MonthlySummary $full) use ($month, $limit): MonthlySummary {
            $days = array_values(array_filter($full->days, fn (DayEntry $day) => $day->date->toDateString() <= $limit));

            if (count($days) === count($full->days)) {
                return $full;
            }

            return new MonthlySummary(
                occupancyId: $full->occupancyId,
                month: $month,
                openingBalance: $full->openingBalance,
                contributed: array_sum(array_map(fn (DayEntry $day) => $day->contributed, $days)),
                obligation: array_sum(array_map(fn (DayEntry $day) => $day->obligation, $days)),
                days: $days,
            );
        });
    }

    /**
     * Ringkasan satu bulan untuk banyak penghuni (jumlah query tetap).
     * Saldo awal bulan selalu sama dengan saldo akhir bulan sebelumnya.
     *
     * @param  iterable<Occupancy>  $occupancies
     * @return Collection<int, MonthlySummary> dengan kunci id occupancy
     */
    public function monthlySummaries(iterable $occupancies, string $month, ?DuesType $duesType = null): Collection
    {
        $occupancies = Collection::make($occupancies);
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth()->startOfDay();
        $ledgers = $this->dailyLedgers($occupancies, $start, $end, $duesType);

        return $occupancies->mapWithKeys(function (Occupancy $occupancy) use ($ledgers, $month) {
            $days = $ledgers[$occupancy->getKey()];
            $contributed = array_sum(array_map(fn (DayEntry $day) => $day->contributed, $days));
            $obligation = array_sum(array_map(fn (DayEntry $day) => $day->obligation, $days));

            // Saldo setelah hari terakhir = saldo awal + setor − kewajiban, jadi saldo awal bisa diturunkan balik.
            $closing = $days[array_key_last($days)]->balanceAfter;

            return [$occupancy->getKey() => new MonthlySummary(
                occupancyId: $occupancy->getKey(),
                month: $month,
                openingBalance: $closing - $contributed + $obligation,
                contributed: $contributed,
                obligation: $obligation,
                days: $days,
            )];
        });
    }

    /**
     * @param  Collection<int, Occupancy>  $occupancies
     * @return Collection<int, OccupancyBalance>
     */
    private function computeBalances(Collection $occupancies, CarbonImmutable $asOf, DuesType $duesType, RateSchedule $schedule): Collection
    {
        $contributed = Contribution::query()
            ->where('dues_type_id', $duesType->getKey())
            ->whereIn('occupancy_id', $occupancies->map->getKey()->all())
            ->whereDate('date', '<=', $asOf->toDateString())
            ->groupBy('occupancy_id')
            ->selectRaw('occupancy_id, SUM(amount) as total')
            ->pluck('total', 'occupancy_id');

        return $occupancies->mapWithKeys(function (Occupancy $occupancy) use ($asOf, $schedule, $contributed) {
            $period = $this->activePeriod($occupancy, $asOf);

            return [$occupancy->getKey() => new OccupancyBalance(
                occupancyId: $occupancy->getKey(),
                asOf: $asOf,
                openingBalance: (int) $occupancy->opening_balance,
                contributed: (int) ($contributed[$occupancy->getKey()] ?? 0),
                obligation: $period === null ? 0 : $schedule->totalBetween($period[0], $period[1]),
                activeDays: $period === null ? 0 : RateSchedule::daysInclusive($period[0], $period[1]),
            )];
        });
    }

    /**
     * Kewajiban satu penghuni dalam rentang tanggal tertentu (kedua tanggal ikut dihitung).
     */
    public function obligationBetween(
        Occupancy $occupancy,
        CarbonInterface|string $from,
        CarbonInterface|string $to,
        ?DuesType $duesType = null,
    ): int {
        $period = $this->activePeriod($occupancy, $this->day($to), $this->day($from));

        return $period === null
            ? 0
            : $this->rateSchedule($duesType ?? $this->jimpitan())->totalBetween($period[0], $period[1]);
    }

    /**
     * Perkiraan jumlah malam yang belum terbayar untuk suatu tunggakan, memakai tarif yang
     * berlaku pada $asOf (dibulatkan ke atas). 0 bila tidak menunggak atau tarifnya 0.
     */
    public function arrearsNights(OccupancyBalance $balance, CarbonInterface|string $asOf, ?DuesType $duesType = null): int
    {
        $rate = $this->rateOn($asOf, $duesType);

        return $rate > 0 ? intdiv($balance->arrears() + $rate - 1, $rate) : 0;
    }

    /**
     * Tarif harian yang berlaku pada suatu tanggal.
     */
    public function rateOn(CarbonInterface|string $date, ?DuesType $duesType = null): int
    {
        return $this->rateSchedule($duesType ?? $this->jimpitan())->rateOn($date);
    }

    public function rateSchedule(DuesType $duesType): RateSchedule
    {
        return new RateSchedule(
            DuesRate::query()
                ->where('dues_type_id', $duesType->getKey())
                ->orderBy('effective_from')
                ->get()
                ->map(fn (DuesRate $rate) => [$rate->effective_from, $rate->amount]),
        );
    }

    /**
     * Rentang hari yang menimbulkan kewajiban bagi penghuni, dibatasi $from s.d. $to.
     * Null bila tidak ada satu hari pun (belum mulai pakai, belum masuk, atau sudah keluar).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function activePeriod(Occupancy $occupancy, CarbonInterface|string $to, CarbonInterface|string|null $from = null): ?array
    {
        $goLive = app(TenantContext::class)->require()->go_live_date;

        // Tanggal mulai pakai belum diatur: aplikasi belum dipakai, belum ada kewajiban.
        if ($goLive === null) {
            return null;
        }

        $start = $this->day($occupancy->starts_on)->max($this->day($goLive));

        if ($from !== null) {
            $start = $start->max($this->day($from));
        }

        $end = $this->day($to);

        if ($occupancy->ends_on !== null) {
            $end = $end->min($this->day($occupancy->ends_on));
        }

        return $end->lt($start) ? null : [$start, $end];
    }

    private function jimpitan(): DuesType
    {
        // Perumahan yang belum mengatur tarif tetap bisa dihitung (tanpa tarif = tanpa kewajiban).
        return DuesType::jimpitan();
    }

    private function day(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
