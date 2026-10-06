<?php

namespace Tests\Feature\Schema;

use App\Enums\DuesPeriod;
use App\Exceptions\InvalidOccupancyPeriodException;
use App\Exceptions\OccupancyOverlapException;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->context = $this->app->make(TenantContext::class);
        $this->context->set($this->tenant);
    }

    public function test_house_code_is_derived_from_block_and_number(): void
    {
        $house = House::factory()->create(['block' => ' a ', 'number' => '07']);

        $this->assertSame('A', $house->block);
        $this->assertSame('A-07', $house->code);
    }

    // DB-02
    public function test_house_code_is_unique_within_a_tenant(): void
    {
        House::factory()->create(['block' => 'A', 'number' => '07']);

        $this->expectException(QueryException::class);

        House::factory()->create(['block' => 'A', 'number' => '07']);
    }

    // DB-02
    public function test_same_house_code_is_allowed_in_another_tenant(): void
    {
        House::factory()->create(['block' => 'A', 'number' => '07']);

        $other = $this->context->run(
            Tenant::factory()->create(),
            fn () => House::factory()->create(['block' => 'A', 'number' => '07']),
        );

        $this->assertSame('A-07', $other->code);
        $this->assertSame(1, House::query()->count());
    }

    /**
     * DB-03: periode yang sudah ada 01/11–15/11.
     *
     * @return array<string, array{string, ?string}>
     */
    public static function overlappingPeriods(): array
    {
        return [
            'mulai di tengah periode lama' => ['2026-11-10', null],
            'mulai tepat di hari keluar' => ['2026-11-15', '2026-11-30'],
            'berakhir tepat di hari masuk' => ['2026-10-01', '2026-11-01'],
            'di dalam periode lama' => ['2026-11-05', '2026-11-06'],
            'menelan periode lama' => ['2026-10-01', '2026-12-31'],
            'tanpa tanggal keluar sejak sebelum periode lama' => ['2026-10-01', null],
        ];
    }

    // DB-03
    #[DataProvider('overlappingPeriods')]
    public function test_overlapping_occupancy_is_rejected(string $startsOn, ?string $endsOn): void
    {
        $house = House::factory()->create();
        Occupancy::factory()->for($house)->between('2026-11-01', '2026-11-15')->create();

        $this->expectException(OccupancyOverlapException::class);

        Occupancy::factory()->for($house)->between($startsOn, $endsOn)->create();
    }

    // DB-03
    public function test_open_ended_occupancy_blocks_any_later_period(): void
    {
        $house = House::factory()->create();
        Occupancy::factory()->for($house)->between('2026-11-01')->create();

        $this->expectException(OccupancyOverlapException::class);

        Occupancy::factory()->for($house)->between('2027-03-01', '2027-03-31')->create();
    }

    public function test_adjacent_and_gapped_occupancies_are_allowed(): void
    {
        $house = House::factory()->create();

        Occupancy::factory()->for($house)->between('2026-11-01', '2026-11-15')->create();
        Occupancy::factory()->for($house)->between('2026-11-16', '2026-11-19')->create();
        Occupancy::factory()->for($house)->between('2026-11-25')->create();
        Occupancy::factory()->for($house)->between('2026-10-01', '2026-10-31')->create();

        $this->assertSame(4, $house->occupancies()->count());
    }

    public function test_same_period_is_allowed_in_another_house(): void
    {
        Occupancy::factory()->between('2026-11-01')->create();
        Occupancy::factory()->between('2026-11-01')->create();

        $this->assertSame(2, Occupancy::query()->count());
    }

    public function test_occupancy_can_be_updated_without_colliding_with_itself(): void
    {
        $house = House::factory()->create();
        $occupancy = Occupancy::factory()->for($house)->between('2026-11-01')->create();

        $occupancy->update(['ends_on' => '2026-11-15']);

        $this->assertSame('2026-11-15', $occupancy->fresh()->ends_on->toDateString());
    }

    public function test_closing_a_period_onto_the_next_one_is_rejected(): void
    {
        $house = House::factory()->create();
        $first = Occupancy::factory()->for($house)->between('2026-11-01', '2026-11-15')->create();
        Occupancy::factory()->for($house)->between('2026-11-20')->create();

        $this->expectException(OccupancyOverlapException::class);

        $first->update(['ends_on' => '2026-11-20']);
    }

    public function test_end_date_before_start_date_is_rejected(): void
    {
        $this->expectException(InvalidOccupancyPeriodException::class);

        Occupancy::factory()->between('2026-11-10', '2026-11-09')->create();
    }

    public function test_house_knows_its_occupancy_on_a_date(): void
    {
        $house = House::factory()->create();
        $first = Occupancy::factory()->for($house)->between('2026-11-01', '2026-11-15')->create();
        $second = Occupancy::factory()->for($house)->between('2026-11-20')->create();

        $this->assertTrue($house->occupancyOn('2026-11-01')->is($first));
        $this->assertTrue($house->occupancyOn('2026-11-15')->is($first));
        $this->assertNull($house->occupancyOn('2026-11-16'));
        $this->assertNull($house->occupancyOn('2026-10-31'));
        $this->assertTrue($house->occupancyOn('2026-11-20')->is($second));
        $this->assertTrue($first->isActiveOn('2026-11-15'));
        $this->assertFalse($first->isActiveOn('2026-11-16'));
    }

    public function test_opening_balance_can_be_negative(): void
    {
        $occupancy = Occupancy::factory()->create(['opening_balance' => -3000, 'opening_note' => 'Disepakati rapat']);

        $this->assertSame(-3000, $occupancy->fresh()->opening_balance);
    }

    public function test_dues_type_and_rate_are_stored_with_tenant(): void
    {
        $rate = DuesRate::factory()->create();

        $this->assertSame($this->tenant->id, $rate->tenant_id);
        $this->assertSame($this->tenant->id, $rate->duesType->tenant_id);
        $this->assertSame(DuesPeriod::Daily, $rate->duesType->period);
        $this->assertSame(500, $rate->fresh()->amount);
    }

    public function test_dues_type_code_is_unique_within_a_tenant(): void
    {
        DuesType::factory()->create();

        $this->expectException(QueryException::class);

        DuesType::factory()->create();
    }

    public function test_rate_effective_date_is_unique_per_dues_type(): void
    {
        $type = DuesType::factory()->create();
        DuesRate::factory()->for($type, 'duesType')->create(['effective_from' => '2026-11-01']);

        $this->expectException(QueryException::class);

        DuesRate::factory()->for($type, 'duesType')->create(['effective_from' => '2026-11-01', 'amount' => 1000]);
    }
}
