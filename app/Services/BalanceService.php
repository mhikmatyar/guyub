<?php

namespace App\Services;

use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\Occupancy;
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
        $occupancies = Collection::make($occupancies);
        $asOf = $this->day($asOf);
        $duesType ??= $this->jimpitan();
        $schedule = $this->rateSchedule($duesType);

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
        return DuesType::query()->where('code', DuesType::JIMPITAN)->firstOrFail();
    }

    private function day(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
