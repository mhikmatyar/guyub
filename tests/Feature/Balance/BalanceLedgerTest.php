<?php

namespace Tests\Feature\Balance;

use App\Enums\BalanceStatus;
use App\Enums\DayStatus;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Services\Balance\DayEntry;
use App\Services\BalanceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Klasifikasi harian & ringkasan bulanan (F07-12 s.d. F07-17).
 * Tarif Rp500/hari mulai 01/11/2026, tanggal mulai pakai 01/11/2026.
 */
class BalanceLedgerTest extends TestCase
{
    use RefreshDatabase;

    private DuesType $jimpitan;

    private BalanceService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(TenantContext::class)->set(Tenant::factory()->create(['go_live_date' => '2026-11-01']));

        $this->jimpitan = DuesType::factory()->create();
        DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);

        $this->service = $this->app->make(BalanceService::class);
    }

    private function occupancy(string $startsOn = '2026-11-01', ?string $endsOn = null, array $attributes = []): Occupancy
    {
        return Occupancy::factory()->between($startsOn, $endsOn)->create($attributes);
    }

    private function pay(Occupancy $occupancy, string $date, int $amount, bool $viaPatrol = false): void
    {
        $factory = Contribution::factory()->forOccupancy($occupancy)->for($this->jimpitan, 'duesType');

        if ($viaPatrol) {
            $session = PatrolSession::query()->whereDate('date', $date)->first()
                ?? PatrolSession::factory()->create(['date' => $date]);
            $factory = $factory->forSession($session);
        }

        $factory->create(['date' => $date, 'amount' => $amount]);
    }

    /**
     * @param  list<DayEntry>  $days
     * @return array<string, string> tanggal => status
     */
    private function statuses(array $days): array
    {
        $statuses = [];

        foreach ($days as $day) {
            $statuses[$day->date->toDateString()] = $day->status->value;
        }

        return $statuses;
    }

    // F07-12
    public function test_days_after_a_lump_sum_are_empty_but_covered(): void
    {
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-01', 15000);

        $days = $this->service->dailyLedger($occupancy, '2026-11-01', '2026-11-30');
        $statuses = $this->statuses($days);

        $this->assertCount(30, $days);
        $this->assertSame('paid', $statuses['2026-11-01']);
        $this->assertSame(14500, $days[0]->balanceAfter);
        $this->assertSame(array_fill(0, 29, 'covered'), array_values(array_slice($statuses, 1)));
        $this->assertSame(0, $days[29]->balanceAfter);
    }

    // F07-13
    public function test_days_without_payment_and_without_balance_are_arrears(): void
    {
        $occupancy = $this->occupancy();

        $days = $this->service->dailyLedger($occupancy, '2026-11-01', '2026-11-09');

        $this->assertSame(array_fill(0, 9, 'arrears'), array_values($this->statuses($days)));
        $this->assertSame(-500, $days[0]->balanceAfter);
        $this->assertSame(-4500, $days[8]->balanceAfter);
        $this->assertSame(500, $days[0]->obligation);
    }

    // F07-14
    public function test_balance_of_exactly_zero_counts_as_covered(): void
    {
        $occupancy = $this->occupancy(attributes: ['opening_balance' => 500, 'opening_note' => 'Titip']);

        $days = $this->service->dailyLedger($occupancy, '2026-11-01', '2026-11-02');

        $this->assertSame(0, $days[0]->balanceAfter);
        $this->assertSame(DayStatus::Covered, $days[0]->status);
        $this->assertSame(-500, $days[1]->balanceAfter);
        $this->assertSame(DayStatus::Arrears, $days[1]->status);
    }

    // F07-15
    public function test_a_zero_record_is_not_a_payment_day(): void
    {
        $covered = $this->occupancy(attributes: ['opening_balance' => 5000, 'opening_note' => 'Titip']);
        $arrears = $this->occupancy();
        $this->pay($covered, '2026-11-02', 0, viaPatrol: true);
        $this->pay($arrears, '2026-11-02', 0, viaPatrol: true);

        $this->assertSame(DayStatus::Covered, $this->service->dailyLedger($covered, '2026-11-02', '2026-11-02')[0]->status);
        $this->assertSame(DayStatus::Arrears, $this->service->dailyLedger($arrears, '2026-11-02', '2026-11-02')[0]->status);
        $this->assertSame(0, $this->service->monthlySummary($arrears, '2026-11')->paidDays);
    }

    // F07-16
    public function test_monthly_summary_adds_up(): void
    {
        $occupancy = $this->occupancy(attributes: ['opening_balance' => 1000, 'opening_note' => 'Titip']);
        $this->pay($occupancy, '2026-11-02', 2000, viaPatrol: true);
        $this->pay($occupancy, '2026-11-10', 0, viaPatrol: true);
        $this->pay($occupancy, '2026-11-20', 5000);

        $summary = $this->service->monthlySummary($occupancy, '2026-11');

        $this->assertSame('2026-11', $summary->month);
        $this->assertSame(1000, $summary->openingBalance);
        $this->assertSame(7000, $summary->contributed);
        $this->assertSame(15000, $summary->obligation);
        $this->assertSame(-7000, $summary->closingBalance);
        $this->assertSame(BalanceStatus::Arrears, $summary->status);
        $this->assertSame(2, $summary->paidDays);
        $this->assertSame(5, $summary->coveredDays);
        $this->assertSame(23, $summary->arrearsDays);
        $this->assertSame(30, $summary->activeDays);
        $this->assertCount(30, $summary->days);

        $statuses = $this->statuses($summary->days);

        $this->assertSame('covered', $statuses['2026-11-01']);
        $this->assertSame('paid', $statuses['2026-11-02']);
        $this->assertSame('covered', $statuses['2026-11-06']);
        $this->assertSame('arrears', $statuses['2026-11-07']);
        $this->assertSame('arrears', $statuses['2026-11-10']);
        $this->assertSame('paid', $statuses['2026-11-20']);
        $this->assertSame(-2000, $summary->days[19]->balanceAfter);
        $this->assertSame('arrears', $statuses['2026-11-30']);

        // Konsisten dengan saldo yang dihitung langsung.
        $this->assertSame($this->service->balance($occupancy, '2026-11-30')->balance, $summary->closingBalance);
        $this->assertSame(-7000, $summary->toArray(withDays: false)['closing_balance']);
        $this->assertArrayNotHasKey('days', $summary->toArray(withDays: false));
    }

    // F07-17
    public function test_opening_balance_of_a_month_is_the_closing_balance_of_the_previous_month(): void
    {
        $occupancy = $this->occupancy(attributes: ['opening_balance' => 1000, 'opening_note' => 'Titip']);
        $this->pay($occupancy, '2026-11-20', 7000);
        $this->pay($occupancy, '2026-12-05', 10000);

        $november = $this->service->monthlySummary($occupancy, '2026-11');
        $december = $this->service->monthlySummary($occupancy, '2026-12');
        $january = $this->service->monthlySummary($occupancy, '2027-01');

        $this->assertSame(-7000, $november->closingBalance);
        $this->assertSame($november->closingBalance, $december->openingBalance);
        $this->assertSame(15500, $december->obligation);
        $this->assertSame(-12500, $december->closingBalance);
        $this->assertSame($december->closingBalance, $january->openingBalance);
        $this->assertSame($this->service->balance($occupancy, '2026-12-31')->balance, $december->closingBalance);
    }

    public function test_month_before_go_live_has_only_the_opening_balance(): void
    {
        $occupancy = $this->occupancy('2026-09-01', attributes: ['opening_balance' => 1000, 'opening_note' => 'Titip']);

        $october = $this->service->monthlySummary($occupancy, '2026-10');

        $this->assertSame(1000, $october->openingBalance);
        $this->assertSame(0, $october->obligation);
        $this->assertSame(1000, $october->closingBalance);
        $this->assertSame(0, $october->activeDays);
        $this->assertSame(31, count(array_filter($october->days, fn (DayEntry $day) => $day->status === DayStatus::Inactive)));
    }

    public function test_days_after_the_resident_left_are_inactive(): void
    {
        $occupancy = $this->occupancy('2026-11-01', '2026-11-15');
        $this->pay($occupancy, '2026-11-05', 5500);

        $summary = $this->service->monthlySummary($occupancy, '2026-11');
        $statuses = $this->statuses($summary->days);

        $this->assertSame(15, $summary->activeDays);
        $this->assertSame(7500, $summary->obligation);
        $this->assertSame(-2000, $summary->closingBalance);
        $this->assertSame('arrears', $statuses['2026-11-15']);
        $this->assertSame('inactive', $statuses['2026-11-16']);
        $this->assertSame('inactive', $statuses['2026-11-30']);
        $this->assertSame(-2000, $summary->days[29]->balanceAfter);
        // 01–04 menunggak, 05 setor, 06–11 tertutup saldo, 12–15 menunggak.
        $this->assertSame(1, $summary->paidDays);
        $this->assertSame(6, $summary->coveredDays);
        $this->assertSame(8, $summary->arrearsDays);
    }

    public function test_late_payment_after_leaving_is_recorded_as_a_payment_day(): void
    {
        $occupancy = $this->occupancy('2026-11-01', '2026-11-15');
        $this->pay($occupancy, '2026-11-25', 7500);

        $summary = $this->service->monthlySummary($occupancy, '2026-11');

        $this->assertSame('paid', $this->statuses($summary->days)['2026-11-25']);
        $this->assertSame(0, $summary->closingBalance);
        $this->assertSame(BalanceStatus::Settled, $summary->status);
    }

    public function test_rate_change_shows_in_the_daily_obligation(): void
    {
        DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 1000, 'effective_from' => '2026-11-16']);
        $occupancy = $this->occupancy();

        $summary = $this->service->monthlySummary($occupancy, '2026-11');

        $this->assertSame(500, $summary->days[14]->obligation);
        $this->assertSame(1000, $summary->days[15]->obligation);
        $this->assertSame(22500, $summary->obligation);
    }

    public function test_bulk_summaries_match_single_ones_with_a_fixed_number_of_queries(): void
    {
        $occupancies = Occupancy::factory()->count(10)->create();
        $occupancies->each(function (Occupancy $occupancy, int $index): void {
            $this->pay($occupancy, '2026-11-03', $index * 2000);
            $this->pay($occupancy, '2026-10-28', 500);
        });

        DB::enableQueryLog();
        $bulk = $this->service->monthlySummaries($occupancies, '2026-11');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(10, $bulk);
        $this->assertLessThanOrEqual(4, $queries);

        foreach ($occupancies as $index => $occupancy) {
            $this->assertSame(500, $bulk[$occupancy->id]->openingBalance);
            $this->assertSame(500 + $index * 2000 - 15000, $bulk[$occupancy->id]->closingBalance);
            $this->assertSame(
                $bulk[$occupancy->id]->toArray(),
                $this->service->monthlySummary($occupancy, '2026-11')->toArray(),
            );
        }
    }

    // PERF-03: laporan tahunan menghitung semua bulan dalam satu lintasan; hasilnya harus sama persis
    // dengan menghitung bulan demi bulan.
    public function test_summaries_for_several_months_match_month_by_month_ones_with_a_fixed_number_of_queries(): void
    {
        DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 1000, 'effective_from' => '2026-12-10']);

        $occupancies = collect([
            $this->occupancy('2026-01-01', null, ['opening_balance' => 4000, 'opening_note' => 'Titip']),
            $this->occupancy('2026-11-01', '2026-12-05'),
            $this->occupancy('2026-12-20'),
            $this->occupancy('2026-11-10', null, ['opening_balance' => -2500, 'opening_note' => 'Tunggakan lama']),
        ]);
        $this->pay($occupancies[0], '2026-10-28', 500);
        $this->pay($occupancies[0], '2026-11-03', 20000);
        $this->pay($occupancies[0], '2027-01-09', 1000);
        $this->pay($occupancies[0], '2027-01-15', 9000);
        $this->pay($occupancies[1], '2026-11-30', 15000);
        $this->pay($occupancies[1], '2026-12-25', 2500);
        $this->pay($occupancies[2], '2026-12-31', 5000);
        $this->pay($occupancies[3], '2026-12-10', 0);

        $months = ['2026-10', '2026-11', '2026-12', '2027-01', '2027-02'];

        DB::enableQueryLog();
        $bulk = $this->service->monthlySummariesForMonths($occupancies, $months, '2027-01-10');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(4, $queries);
        // Februari 2027 seluruhnya sesudah batas hitung.
        $this->assertSame(['2026-10', '2026-11', '2026-12', '2027-01'], array_keys($bulk));

        foreach (array_keys($bulk) as $month) {
            $single = $this->service->monthlySummariesUpTo($occupancies, $month, '2027-01-10');

            foreach ($occupancies as $occupancy) {
                $this->assertSame($single[$occupancy->id]->toArray(), $bulk[$month][$occupancy->id]->toArray(), "{$month} penghuni {$occupancy->id}");
            }
        }

        // Januari dipotong sampai tanggal 10: setoran tanggal 15 belum terhitung.
        $this->assertCount(10, $bulk['2027-01'][$occupancies[0]->id]->days);
        $this->assertSame(1000, $bulk['2027-01'][$occupancies[0]->id]->contributed);
        $this->assertSame([], $this->service->monthlySummariesForMonths($occupancies, [], '2027-01-10'));
    }
}
