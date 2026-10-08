<?php

namespace Tests\Feature\Report;

use App\Enums\PatrolSessionStatus;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupReportTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = '/griya-demo/laporan/kelompok';

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolPeriod $period;

    private PatrolPeriod $oldPeriod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Asri', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $this->oldPeriod = PatrolPeriod::factory()->create(['starts_on' => '2026-07-01', 'ends_on' => '2026-09-30', 'is_active' => false]);
            $this->period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31', 'is_active' => true]);

            // Kelompok 1 (Senin): 3 anggota, 3 sesi.
            $one = PatrolGroup::factory()->for($this->period, 'period')->numbered(1, 1)->create();
            [$anwar, $budi, $cecep] = collect(['Pak Anwar', 'Pak Budi', 'Pak Cecep'])->map(fn (string $name) => PatrolMember::factory()->for($one, 'group')->create(['name' => $name]))->all();
            // Anggota yang sudah dihapus tetapi pernah hadir.
            $dedi = PatrolMember::factory()->for($one, 'group')->create(['name' => 'Pak Dedi']);

            $this->patrol($one, '2026-10-05', PatrolSessionStatus::Confirmed, 48500, 48500, [$anwar, $budi, $dedi]);
            $this->patrol($one, '2026-10-12', PatrolSessionStatus::Confirmed, 40000, 38000, [$anwar]);
            $this->patrol($one, '2026-10-19', PatrolSessionStatus::Submitted, 30000, null, [$anwar, $budi]);
            $dedi->delete();

            // Kelompok 2 (Selasa): 2 anggota, 1 sesi dengan uang lebih.
            $two = PatrolGroup::factory()->for($this->period, 'period')->numbered(2, 2)->create();
            $eko = PatrolMember::factory()->for($two, 'group')->create(['name' => 'Pak Eko']);
            PatrolMember::factory()->for($two, 'group')->create(['name' => 'Pak Fajar']);
            $this->patrol($two, '2026-10-06', PatrolSessionStatus::Confirmed, 20000, 21000, [$eko]);

            // Kelompok 3 (Rabu): belum pernah bertugas.
            $three = PatrolGroup::factory()->for($this->period, 'period')->numbered(3, 3)->create();
            PatrolMember::factory()->for($three, 'group')->create(['name' => 'Pak Gani']);

            // Malam tanpa ronda bukan sesi kelompok mana pun.
            PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-10-07']);

            // Periode lama punya kelompok dan sesinya sendiri.
            $old = PatrolGroup::factory()->for($this->oldPeriod, 'period')->numbered(1, 1)->create();
            $this->patrol($old, '2026-09-07', PatrolSessionStatus::Confirmed, 99000, 99000, []);
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  list<PatrolMember>  $attendees
     */
    private function patrol(PatrolGroup $group, string $date, PatrolSessionStatus $status, int $recorded, ?int $received, array $attendees): PatrolSession
    {
        $session = PatrolSession::factory()->create([
            'date' => $date,
            'patrol_group_id' => $group->id,
            'status' => $status,
            'recorded_total' => $recorded,
            'received_amount' => $received,
            'difference' => $received === null ? null : $received - $recorded,
        ]);
        $session->attendees()->attach(collect($attendees)->pluck('id'));

        return $session;
    }

    // F14-01
    public function test_recap_shows_sessions_totals_attendance_and_differences_per_group(): void
    {
        $this->get(self::REPORT)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Groups')
            ->where('report.period.id', $this->period->id)
            ->where('report.period.starts_on', '2026-10-01')
            ->where('report.period.ends_on', '2026-12-31')
            ->where('report.period.is_active', true)
            ->has('report.groups', 3)
            ->where('report.groups.0.name', 'Kelompok 1')
            ->where('report.groups.0.weekday', 'Senin')
            ->where('report.groups.0.members_count', 3)
            ->where('report.groups.0.sessions', 3)
            ->where('report.groups.0.recorded', 118500)
            // Hanya uang sesi yang sudah dicocokkan bendahara.
            ->where('report.groups.0.received', 86500)
            // 6 kali hadir dari 3 sesi: rata-rata 2,0 petugas; 6 dari 9 kemungkinan = 67%.
            ->where('report.groups.0.attendance', ['present' => 6, 'possible' => 9, 'average_tenths' => 20, 'percent' => 67])
            ->where('report.groups.0.members', [
                ['name' => 'Pak Anwar', 'present' => 3, 'removed' => false],
                ['name' => 'Pak Budi', 'present' => 2, 'removed' => false],
                ['name' => 'Pak Cecep', 'present' => 0, 'removed' => false],
                ['name' => 'Pak Dedi', 'present' => 1, 'removed' => true],
            ])
            // Satu sesi kurang 2.000.
            ->where('report.groups.0.differences', ['count' => 1, 'total' => -2000])
            ->where('report.groups.1.name', 'Kelompok 2')
            ->where('report.groups.1.sessions', 1)
            ->where('report.groups.1.recorded', 20000)
            ->where('report.groups.1.received', 21000)
            ->where('report.groups.1.attendance', ['present' => 1, 'possible' => 2, 'average_tenths' => 10, 'percent' => 50])
            ->where('report.groups.1.differences', ['count' => 1, 'total' => 1000])
            ->where('report.totals', ['sessions' => 4, 'recorded' => 138500, 'received' => 107500, 'difference_count' => 2, 'difference_total' => -1000])
            ->has('periods', 2)
            ->where('periods.0.id', $this->period->id)
            ->where('month', '2026-11'));
    }

    // F14-02
    public function test_group_that_never_patrolled_is_listed_with_zeroes(): void
    {
        $this->get(self::REPORT)->assertInertia(fn (Assert $page) => $page
            ->where('report.groups.2.name', 'Kelompok 3')
            ->where('report.groups.2.weekday', 'Rabu')
            ->where('report.groups.2.members_count', 1)
            ->where('report.groups.2.sessions', 0)
            ->where('report.groups.2.recorded', 0)
            ->where('report.groups.2.received', 0)
            ->where('report.groups.2.attendance', ['present' => 0, 'possible' => 0, 'average_tenths' => 0, 'percent' => 0])
            ->where('report.groups.2.members', [['name' => 'Pak Gani', 'present' => 0, 'removed' => false]])
            ->where('report.groups.2.differences', ['count' => 0, 'total' => 0]));
    }

    public function test_another_period_can_be_chosen_and_unknown_periods_fall_back_to_the_active_one(): void
    {
        $this->get(self::REPORT.'?periode='.$this->oldPeriod->id)->assertInertia(fn (Assert $page) => $page
            ->where('report.period.id', $this->oldPeriod->id)
            ->where('report.period.is_active', false)
            ->has('report.groups', 1)
            ->where('report.groups.0.sessions', 1)
            ->where('report.groups.0.recorded', 99000));

        foreach (['999999', 'abc'] as $unknown) {
            $this->get(self::REPORT.'?periode='.$unknown)->assertInertia(fn (Assert $page) => $page->where('report.period.id', $this->period->id));
        }

        // Periode perumahan lain tidak bisa dibuka.
        $other = Tenant::factory()->create(['slug' => 'taman-sari', 'timezone' => 'Asia/Jakarta']);
        $foreign = $this->context->run($other, fn () => PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']));
        $this->get(self::REPORT.'?periode='.$foreign->id)->assertInertia(fn (Assert $page) => $page->where('report.period.id', $this->period->id));
    }

    public function test_estate_without_a_schedule_period_shows_an_empty_report(): void
    {
        $other = Tenant::factory()->create(['slug' => 'taman-sari', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->actingAs(User::factory()->forTenant($other)->treasurer()->create());

        $this->get('/taman-sari/laporan/kelompok')->assertOk()->assertInertia(fn (Assert $page) => $page->where('report', null)->where('periods', []));
    }

    public function test_admin_dashboard_carries_the_recap_and_only_staff_can_open_the_report(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get(self::REPORT)->assertRedirect('/griya-demo/login');

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi']));
        $this->get(self::REPORT)->assertOk();
        $this->get('/griya-demo/admin')->assertInertia(fn (Assert $page) => $page
            ->where('groupRecap.period.id', $this->period->id)
            ->where('groupRecap.groups.0.sessions', 3)
            ->where('groupRecap.groups.2.sessions', 0));
    }
}
