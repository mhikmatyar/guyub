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
        $paidByDay = $this->paidByDay($occupancies, $from, $to, $duesType);
        $calendar = $this->calendar($from, $to, $schedule);

        $ledgers = [];

        foreach ($occupancies as $occupancy) {
            $id = $occupancy->getKey();
            [$activeFrom, $activeTo] = $this->activeDays($occupancy, $from, $to);

            $ledgers[$id] = iterator_to_array(
                $this->walkLedger($calendar, $activeFrom, $activeTo, $paidByDay[$id] ?? [], (int) $before[$id]->balance),
                false,
            );
        }

        return $ledgers;
    }

    /**
     * Setoran, kewajiban, dan saldo akhir per bulan untuk banyak penghuni (laporan tahunan).
     *
     * Dihitung sambil lalu, tanpa membangun catatan harian: memakai memori yang sama berapa pun
     * jumlah harinya, sehingga setahun untuk 100 rumah tidak lagi menyimpan ±36.000 DayEntry.
     * Bulan di luar $months, atau sesudah $upTo, tidak ada di hasil.
     *
     * @param  iterable<Occupancy>  $occupancies
     * @param  list<string>  $months  "YYYY-MM"
     * @return array<string, array<int, array{contributed: int, obligation: int, closing_balance: int}>> kunci bulan, lalu id occupancy
     */
    public function monthlyTotalsForMonths(iterable $occupancies, array $months, CarbonInterface|string $upTo, ?DuesType $duesType = null): array
    {
        if ($months === []) {
            return [];
        }

        $occupancies = Collection::make($occupancies);
        $from = CarbonImmutable::createFromFormat('!Y-m', min($months))->startOfMonth();
        $to = CarbonImmutable::createFromFormat('!Y-m', max($months))->endOfMonth()->startOfDay()->min($this->day($upTo));

        if ($to->lt($from)) {
            return [];
        }

        $duesType ??= $this->jimpitan();
        $schedule = $this->rateSchedule($duesType);
        $before = $this->computeBalances($occupancies, $from->subDay(), $duesType, $schedule);
        $paidByDay = $this->paidByDay($occupancies, $from, $to, $duesType);
        $calendar = $this->calendar($from, $to, $schedule);
        $wanted = array_flip($months);
        $totals = [];

        foreach ($occupancies as $occupancy) {
            $id = $occupancy->getKey();
            [$activeFrom, $activeTo] = $this->activeDays($occupancy, $from, $to);

            foreach ($this->walkLedger($calendar, $activeFrom, $activeTo, $paidByDay[$id] ?? [], (int) $before[$id]->balance) as $day) {
                $month = substr($day->date->toDateString(), 0, 7);

                if (! isset($wanted[$month])) {
                    continue;
                }

                $totals[$month][$id] ??= ['contributed' => 0, 'obligation' => 0, 'closing_balance' => 0];
                $totals[$month][$id]['contributed'] += $day->contributed;
                $totals[$month][$id]['obligation'] += $day->obligation;
                // Saldo setelah hari terakhir bulan itu = saldo akhir bulan (hari berikutnya menimpanya).
                $totals[$month][$id]['closing_balance'] = $day->balanceAfter;
            }
        }

        return $totals;
    }

    /**
     * Setoran per penghuni per hari dalam rentang. Catatan bernilai 0 tidak mengubah apa pun.
     *
     * @return array<int, array<string, int>> kunci id occupancy, lalu "YYYY-MM-DD"
     */
    private function paidByDay(Collection $occupancies, CarbonImmutable $from, CarbonImmutable $to, DuesType $duesType): array
    {
        $paidByDay = [];

        // cursor(): baris dibaca satu per satu, tidak ditampung seluruhnya sebagai objek.
        $rows = Contribution::query()
            ->where('dues_type_id', $duesType->getKey())
            ->whereIn('occupancy_id', $occupancies->map->getKey()->all())
            // Kolom `date` bertipe DATE, jadi dibandingkan langsung: whereDate() membungkusnya
            // dengan DATE(...) dan index tanggal tidak terpakai.
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<=', $to->toDateString())
            ->groupBy('occupancy_id', 'date')
            ->selectRaw('occupancy_id, date, SUM(amount) as total')
            ->toBase()
            ->cursor();

        foreach ($rows as $row) {
            // Kolom DATE dari query dasar sudah berbentuk "YYYY-MM-DD".
            $paidByDay[$row->occupancy_id][substr((string) $row->date, 0, 10)] = (int) $row->total;
        }

        return $paidByDay;
    }

    /**
     * Kalender rentang (tanggal + tarifnya) disusun sekali lalu dipakai semua penghuni.
     *
     * @return array<string, array{0: CarbonImmutable, 1: int}> kunci "YYYY-MM-DD"
     */
    private function calendar(CarbonImmutable $from, CarbonImmutable $to, RateSchedule $schedule): array
    {
        $calendar = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $calendar[$date->toDateString()] = [$date, $schedule->rateOn($date)];
        }

        return $calendar;
    }

    /**
     * Tanggal awal dan akhir masa aktif penghuni dalam rentang, dalam bentuk "YYYY-MM-DD" (null bila tidak aktif).
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function activeDays(Occupancy $occupancy, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $period = $this->activePeriod($occupancy, $to, $from);

        return $period === null ? [null, null] : [$period[0]->toDateString(), $period[1]->toDateString()];
    }

    /**
     * Buku harian satu penghuni, dihasilkan satu hari per satu. Hasilnya tidak ditampung di memori
     * kecuali pemanggil memintanya.
     *
     * @param  array<string, array{0: CarbonImmutable, 1: int}>  $calendar
     * @param  array<string, int>  $paidOn
     * @return \Generator<int, DayEntry>
     */
    private function walkLedger(array $calendar, ?string $activeFrom, ?string $activeTo, array $paidOn, int $running): \Generator
    {
        foreach ($calendar as $day => [$date, $rate]) {
            $active = $activeFrom !== null && $day >= $activeFrom && $day <= $activeTo;
            $obligation = $active ? $rate : 0;
            $paid = $paidOn[$day] ?? 0;
            $running += $paid - $obligation;

            yield new DayEntry(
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
        $full = $this->monthlySummaries($occupancies, $month, $duesType);

        // Bulan yang sudah lewat seluruhnya tidak perlu dipotong.
        if ($limit >= CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString()) {
            return $full;
        }

        return $full->map(function (MonthlySummary $full) use ($month, $limit): MonthlySummary {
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
     * monthlySummariesUpTo() untuk beberapa bulan sekaligus (laporan tahunan). Buku harian dihitung
     * satu kali untuk seluruh rentang lalu dipotong per bulan, jadi jumlah query tetap berapa pun
     * jumlah bulannya. Bulan yang seluruhnya sesudah $upTo tidak ada di hasil.
     *
     * @param  iterable<Occupancy>  $occupancies
     * @param  list<string>  $months  "YYYY-MM"
     * @return array<string, Collection<int, MonthlySummary>> kunci bulan, lalu id occupancy
     */
    public function monthlySummariesForMonths(iterable $occupancies, array $months, CarbonInterface|string $upTo, ?DuesType $duesType = null): array
    {
        if ($months === []) {
            return [];
        }

        $occupancies = Collection::make($occupancies);
        $from = CarbonImmutable::createFromFormat('!Y-m', min($months))->startOfMonth();
        $to = CarbonImmutable::createFromFormat('!Y-m', max($months))->endOfMonth()->startOfDay()->min($this->day($upTo));

        if ($to->lt($from)) {
            return [];
        }

        $ledgers = $this->dailyLedgers($occupancies, $from, $to, $duesType);

        // Letak tiap bulan di dalam buku harian (sama untuk semua penghuni).
        $offsets = [];
        $index = 0;

        for ($date = $from; $date->lte($to); $date = $date->addDay(), $index++) {
            $month = $date->format('Y-m');
            $offsets[$month] ??= [$index, 0];
            $offsets[$month][1]++;
        }

        $summaries = [];

        foreach ($months as $month) {
            if (! isset($offsets[$month])) {
                continue;
            }

            [$offset, $length] = $offsets[$month];

            $summaries[$month] = $occupancies->mapWithKeys(fn (Occupancy $occupancy) => [
                $occupancy->getKey() => $this->summarize($occupancy->getKey(), $month, array_slice($ledgers[$occupancy->getKey()], $offset, $length)),
            ]);
        }

        return $summaries;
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

        return $occupancies->mapWithKeys(fn (Occupancy $occupancy) => [
            $occupancy->getKey() => $this->summarize($occupancy->getKey(), $month, $ledgers[$occupancy->getKey()]),
        ]);
    }

    /**
     * @param  non-empty-list<DayEntry>  $days  hari-hari bulan itu, urut tanggal
     */
    private function summarize(int $occupancyId, string $month, array $days): MonthlySummary
    {
        $contributed = array_sum(array_map(fn (DayEntry $day) => $day->contributed, $days));
        $obligation = array_sum(array_map(fn (DayEntry $day) => $day->obligation, $days));

        // Saldo setelah hari terakhir = saldo awal + setor − kewajiban, jadi saldo awal bisa diturunkan balik.
        $closing = $days[array_key_last($days)]->balanceAfter;

        return new MonthlySummary(
            occupancyId: $occupancyId,
            month: $month,
            openingBalance: $closing - $contributed + $obligation,
            contributed: $contributed,
            obligation: $obligation,
            days: $days,
        );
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
            ->where('date', '<=', $asOf->toDateString())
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
