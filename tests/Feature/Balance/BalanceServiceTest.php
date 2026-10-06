<?php

namespace Tests\Feature\Balance;

use App\Enums\BalanceStatus;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Services\BalanceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Skenario F-07 (QA.md). Kecuali disebut lain: tarif Rp500/hari mulai 01/11/2026,
 * tanggal mulai pakai 01/11/2026.
 */
class BalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    private DuesType $jimpitan;

    private BalanceService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->context->set($this->tenant);

        $this->jimpitan = DuesType::factory()->create();
        DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);

        $this->service = $this->app->make(BalanceService::class);
    }

    private function occupancy(string $startsOn = '2026-11-01', ?string $endsOn = null, array $attributes = []): Occupancy
    {
        return Occupancy::factory()->between($startsOn, $endsOn)->create($attributes);
    }

    private function pay(Occupancy $occupancy, string $date, int $amount, ?PatrolSession $session = null): Contribution
    {
        $factory = Contribution::factory()->forOccupancy($occupancy)->for($this->jimpitan, 'duesType');

        if ($session !== null) {
            $factory = $factory->forSession($session);
        }

        return $factory->create(['date' => $date, 'amount' => $amount]);
    }

    // F07-01
    public function test_no_payment_means_arrears(): void
    {
        $result = $this->service->balance($this->occupancy(), '2026-11-10');

        $this->assertSame(10, $result->activeDays);
        $this->assertSame(5000, $result->obligation);
        $this->assertSame(-5000, $result->balance);
        $this->assertSame(BalanceStatus::Arrears, $result->status);
        $this->assertSame(5000, $result->arrears());
    }

    // F07-02
    public function test_lump_sum_payment_covers_the_whole_month(): void
    {
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-01', 15000);

        $result = $this->service->balance($occupancy, '2026-11-30');

        $this->assertSame(15000, $result->obligation);
        $this->assertSame(0, $result->balance);
        $this->assertSame(BalanceStatus::Settled, $result->status);
    }

    // F07-03
    public function test_lump_sum_payment_is_a_deposit_mid_month(): void
    {
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-01', 15000);

        $result = $this->service->balance($occupancy, '2026-11-10');

        $this->assertSame(10000, $result->balance);
        $this->assertSame(BalanceStatus::Overpaid, $result->status);
        $this->assertSame(0, $result->arrears());
    }

    // F07-04
    public function test_back_payment_settles_arrears(): void
    {
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-10', 5000);

        $this->assertSame(-4500, $this->service->balance($occupancy, '2026-11-09')->balance);
        $this->assertSame(0, $this->service->balance($occupancy, '2026-11-10')->balance);
        $this->assertSame(BalanceStatus::Settled, $this->service->balance($occupancy, '2026-11-10')->status);
    }

    // F07-05
    public function test_rate_change_mid_month_uses_the_rate_of_each_day(): void
    {
        DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 1000, 'effective_from' => '2026-11-16']);

        $result = $this->service->balance($this->occupancy(), '2026-11-30');

        $this->assertSame(22500, $result->obligation);
        $this->assertSame(500, $this->service->rateOn('2026-11-15'));
        $this->assertSame(1000, $this->service->rateOn('2026-11-16'));
    }

    // F07-06
    public function test_change_of_resident_freezes_old_balance_and_starts_new_at_zero(): void
    {
        $house = House::factory()->create();
        $residentA = Occupancy::factory()->for($house)->between('2026-11-01', '2026-11-15')->create();
        $residentB = Occupancy::factory()->for($house)->between('2026-11-20')->create();
        $this->pay($residentA, '2026-11-05', 5500);

        // A: 15 hari × 500 = 7.500, setor 5.500 → −2.000, dan tidak bertambah setelah keluar.
        $this->assertSame(-2000, $this->service->balance($residentA, '2026-11-15')->balance);
        $this->assertSame(-2000, $this->service->balance($residentA, '2026-11-30')->balance);
        $this->assertSame(-2000, $this->service->balance($residentA, '2027-06-30')->balance);

        // B mulai dari 0 dan tidak mewarisi tunggakan A.
        $this->assertSame(0, $this->service->balance($residentB, '2026-11-19')->balance);
        $this->assertSame(0, $this->service->balance($residentB, '2026-11-19')->obligation);
        $this->assertSame(-500, $this->service->balance($residentB, '2026-11-20')->balance);

        // 16–19/11 rumah kosong: tidak ada kewajiban bagi siapa pun.
        $this->assertSame(0, $this->service->obligationBetween($residentA, '2026-11-16', '2026-11-19'));
        $this->assertSame(0, $this->service->obligationBetween($residentB, '2026-11-16', '2026-11-19'));
    }

    // F07-07
    public function test_vacant_house_has_no_obligation(): void
    {
        $house = House::factory()->create();
        $former = Occupancy::factory()->for($house)->between('2026-10-01', '2026-10-31')->create();

        $this->assertNull($house->occupancyOn('2026-11-15'));
        $this->assertSame(0, $this->service->obligationBetween($former, '2026-11-01', '2026-11-30'));
        $this->assertSame(0, $this->service->balance($former, '2026-11-30')->obligation);
        $this->assertSame(0, $this->service->balance($former, '2026-11-30')->activeDays);
    }

    // F07-08
    public function test_night_without_session_still_counts_as_obligation(): void
    {
        $occupancy = $this->occupancy();
        PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-11-05']);

        $this->assertSame(500, $this->service->obligationBetween($occupancy, '2026-11-05', '2026-11-05'));
        $this->assertSame(5000, $this->service->balance($occupancy, '2026-11-10')->obligation);
    }

    // F07-09
    public function test_obligation_starts_on_the_go_live_date(): void
    {
        $occupancy = $this->occupancy('2026-09-01');

        $result = $this->service->balance($occupancy, '2026-11-10');

        $this->assertSame(10, $result->activeDays);
        $this->assertSame(5000, $result->obligation);
        $this->assertSame(0, $this->service->balance($occupancy, '2026-10-31')->obligation);
    }

    // F07-10
    public function test_opening_balance_is_included(): void
    {
        $deposit = $this->occupancy(attributes: ['opening_balance' => 10000, 'opening_note' => 'Titip sebelum mudik']);
        $agreedArrears = $this->occupancy(attributes: ['opening_balance' => -3000, 'opening_note' => 'Disepakati rapat']);

        $this->assertSame(5000, $this->service->balance($deposit, '2026-11-10')->balance);
        $this->assertSame(BalanceStatus::Overpaid, $this->service->balance($deposit, '2026-11-10')->status);
        $this->assertSame(-8000, $this->service->balance($agreedArrears, '2026-11-10')->balance);
    }

    // F07-11
    public function test_patrol_and_direct_payments_count_the_same(): void
    {
        $occupancy = $this->occupancy();
        $session = PatrolSession::factory()->create(['date' => '2026-11-02']);
        $this->pay($occupancy, '2026-11-02', 2000, $session);
        $this->pay($occupancy, '2026-11-03', 3000);

        $result = $this->service->balance($occupancy, '2026-11-10');

        $this->assertSame(5000, $result->contributed);
        $this->assertSame(0, $result->balance);
    }

    public function test_payments_after_the_calculation_date_are_ignored(): void
    {
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-11', 15000);

        $this->assertSame(-5000, $this->service->balance($occupancy, '2026-11-10')->balance);
        $this->assertSame(9500, $this->service->balance($occupancy, '2026-11-11')->balance);
    }

    public function test_before_the_resident_moves_in_only_opening_balance_counts(): void
    {
        $occupancy = $this->occupancy('2026-11-20', attributes: ['opening_balance' => 2000]);

        $result = $this->service->balance($occupancy, '2026-11-10');

        $this->assertSame(0, $result->obligation);
        $this->assertSame(0, $result->activeDays);
        $this->assertSame(2000, $result->balance);
    }

    public function test_payments_of_another_dues_type_are_not_mixed_in(): void
    {
        $occupancy = $this->occupancy();
        $other = DuesType::factory()->create(['code' => 'sampah', 'name' => 'Sampah']);
        Contribution::factory()->forOccupancy($occupancy)->for($other, 'duesType')->create(['date' => '2026-11-02', 'amount' => 20000]);

        $this->assertSame(-5000, $this->service->balance($occupancy, '2026-11-10')->balance);
    }

    public function test_no_obligation_before_go_live_date_is_set(): void
    {
        $this->tenant->update(['go_live_date' => null]);
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-02', 1000);

        $result = $this->service->balance($occupancy, '2026-11-10');

        $this->assertSame(0, $result->obligation);
        $this->assertSame(1000, $result->balance);
    }

    public function test_bulk_balances_match_single_balances_with_a_fixed_number_of_queries(): void
    {
        $occupancies = Occupancy::factory()->count(12)->create();
        $occupancies->each(fn (Occupancy $occupancy, int $index) => $this->pay($occupancy, '2026-11-03', $index * 1000));

        DB::enableQueryLog();
        $bulk = $this->service->balances($occupancies, '2026-11-10');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(12, $bulk);
        $this->assertLessThanOrEqual(3, $queries);

        foreach ($occupancies as $index => $occupancy) {
            $this->assertSame($index * 1000 - 5000, $bulk[$occupancy->id]->balance);
            $this->assertSame($bulk[$occupancy->id]->toArray(), $this->service->balance($occupancy, '2026-11-10')->toArray());
        }
    }

    public function test_balances_never_include_another_tenants_data(): void
    {
        $occupancy = $this->occupancy();
        $this->pay($occupancy, '2026-11-02', 5000);

        $this->context->run(Tenant::factory()->create(['go_live_date' => '2026-11-01']), function (): void {
            $type = DuesType::factory()->create();
            DuesRate::factory()->for($type, 'duesType')->create(['amount' => 9000, 'effective_from' => '2026-11-01']);
            $other = Occupancy::factory()->create();

            $this->assertSame(-90000, $this->app->make(BalanceService::class)->balance($other, '2026-11-10')->balance);
        });

        $this->assertSame(0, $this->service->balance($occupancy, '2026-11-10')->balance);
    }
}
