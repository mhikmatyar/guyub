<?php

namespace Tests\Feature\Schema;

use App\Enums\ContributionSource;
use App\Enums\PatrolSessionStatus;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatrolSchemaTest extends TestCase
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

    // DB-05
    public function test_only_one_session_per_night_per_tenant(): void
    {
        $group = PatrolGroup::factory()->create();
        PatrolSession::factory()->for($group, 'group')->create(['date' => '2026-11-02']);

        $this->expectException(QueryException::class);

        PatrolSession::factory()->for($group, 'group')->create(['date' => '2026-11-02']);
    }

    // DB-05
    public function test_no_session_marker_also_occupies_the_night(): void
    {
        PatrolSession::factory()->noSession()->create(['date' => '2026-11-02']);

        $this->expectException(QueryException::class);

        PatrolSession::factory()->create(['date' => '2026-11-02']);
    }

    // DB-05
    public function test_another_tenant_can_have_a_session_on_the_same_night(): void
    {
        PatrolSession::factory()->create(['date' => '2026-11-02']);

        $other = $this->context->run(
            Tenant::factory()->create(),
            fn () => PatrolSession::factory()->create(['date' => '2026-11-02']),
        );

        $this->assertNotSame($this->tenant->id, $other->tenant_id);
        $this->assertSame(1, PatrolSession::query()->count());
    }

    // DB-06
    public function test_only_one_patrol_contribution_per_house_per_session(): void
    {
        $session = PatrolSession::factory()->create();
        $occupancy = Occupancy::factory()->create();
        $type = DuesType::factory()->create();

        Contribution::factory()->forOccupancy($occupancy)->forSession($session)->for($type, 'duesType')->create();

        $this->expectException(QueryException::class);

        Contribution::factory()->forOccupancy($occupancy)->forSession($session)->for($type, 'duesType')->create(['amount' => 1000]);
    }

    // DB-06
    public function test_same_house_can_be_recorded_in_different_sessions_and_directly(): void
    {
        $group = PatrolGroup::factory()->create();
        $first = PatrolSession::factory()->for($group, 'group')->create(['date' => '2026-11-02']);
        $second = PatrolSession::factory()->for($group, 'group')->create(['date' => '2026-11-09']);
        $occupancy = Occupancy::factory()->create();
        $type = DuesType::factory()->create();
        $factory = Contribution::factory()->forOccupancy($occupancy)->for($type, 'duesType');

        $factory->forSession($first)->create();
        $factory->forSession($second)->create();
        $factory->create(['amount' => 15000]);
        $factory->create(['amount' => 5000]);

        $this->assertSame(4, Contribution::query()->count());
        $this->assertSame(21000, (int) Contribution::query()->sum('amount'));
    }

    // DB-07
    public function test_client_uuid_is_unique(): void
    {
        $uuid = (string) Str::uuid();
        $type = DuesType::factory()->create();

        Contribution::factory()->for($type, 'duesType')->create(['client_uuid' => $uuid]);

        $this->expectException(QueryException::class);

        Contribution::factory()->for($type, 'duesType')->create(['client_uuid' => $uuid]);
    }

    // DB-08
    public function test_weekday_is_unique_within_a_period(): void
    {
        $period = PatrolPeriod::factory()->create();
        PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();

        $this->expectException(QueryException::class);

        PatrolGroup::factory()->for($period, 'period')->numbered(2, 1)->create();
    }

    public function test_group_number_is_unique_within_a_period(): void
    {
        $period = PatrolPeriod::factory()->create();
        PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();

        $this->expectException(QueryException::class);

        PatrolGroup::factory()->for($period, 'period')->numbered(1, 2)->create();
    }

    // DB-08
    public function test_seven_groups_fit_in_one_period_and_weekdays_repeat_across_periods(): void
    {
        $period = PatrolPeriod::factory()->create();

        foreach (range(1, 7) as $number) {
            PatrolGroup::factory()->for($period, 'period')->numbered($number, $number % 7)->create();
        }

        $next = PatrolPeriod::factory()->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-03-31']);
        PatrolGroup::factory()->for($next, 'period')->numbered(1, 1)->create();

        $this->assertSame(7, $period->groups()->count());
        $this->assertSame(8, PatrolGroup::query()->count());
    }

    public function test_group_pin_is_hashed_and_hidden(): void
    {
        $group = PatrolGroup::factory()->create(['pin_hash' => '654321']);

        $this->assertNotSame('654321', $group->pin_hash);
        $this->assertTrue(Hash::check('654321', $group->pin_hash));
        $this->assertArrayNotHasKey('pin_hash', $group->toArray());
    }

    public function test_session_records_attending_members_once(): void
    {
        $group = PatrolGroup::factory()->create();
        $members = PatrolMember::factory()->count(3)->for($group, 'group')->create();
        $session = PatrolSession::factory()->for($group, 'group')->create();

        $session->attendees()->attach($members->take(2));

        $this->assertSame(2, $session->attendees()->count());
        $this->assertSame(3, $group->members()->count());

        $this->expectException(QueryException::class);

        $session->attendees()->attach($members->first());
    }

    public function test_session_defaults_and_status_cast(): void
    {
        $session = PatrolSession::factory()->create()->fresh();

        $this->assertSame(PatrolSessionStatus::Open, $session->status);
        $this->assertSame(0, $session->recorded_total);
        $this->assertNull($session->received_amount);
        $this->assertFalse($session->isLocked());
        $this->assertSame('2026-11-02', $session->date->toDateString());

        $session->update(['status' => PatrolSessionStatus::Confirmed]);

        $this->assertTrue($session->isLocked());
    }

    public function test_contribution_amount_can_be_zero_but_not_negative(): void
    {
        $type = DuesType::factory()->create();
        $zero = Contribution::factory()->for($type, 'duesType')->create(['amount' => 0]);

        $this->assertSame(0, $zero->fresh()->amount);
        $this->assertSame(ContributionSource::Direct, $zero->fresh()->source);

        $this->expectException(QueryException::class);

        Contribution::factory()->for($type, 'duesType')->create(['amount' => -500]);
    }

    public function test_contribution_keeps_house_of_its_occupancy_and_recorder(): void
    {
        $group = PatrolGroup::factory()->create();
        $session = PatrolSession::factory()->for($group, 'group')->create();
        $occupancy = Occupancy::factory()->create();

        $contribution = Contribution::factory()->forOccupancy($occupancy)->forSession($session)->make();
        $contribution->recordedBy()->associate($group);
        $contribution->save();

        $fresh = $contribution->fresh();

        $this->assertSame($occupancy->house_id, $fresh->house_id);
        $this->assertTrue($fresh->recordedBy->is($group));
        $this->assertTrue($fresh->patrolSession->is($session));
        $this->assertSame($this->tenant->id, $fresh->tenant_id);
    }
}
