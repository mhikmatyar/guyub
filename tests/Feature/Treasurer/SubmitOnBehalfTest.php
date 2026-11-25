<?php

namespace Tests\Feature\Treasurer;

use App\Enums\PatrolSessionStatus;
use App\Models\AuditLog;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bendahara menyerahkan sesi yang belum diserahkan petugas, atas nama kelompok (T-71, PRD F-05).
 */
class SubmitOnBehalfTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private PatrolGroup $group;

    private DuesType $jimpitan;

    /** @var list<Occupancy> penghuni A-01, A-02, B-01 */
    private array $occupancies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-13 23:30:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->group = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();

            $this->occupancies = collect([['A', '01'], ['A', '02'], ['B', '01']])->map(fn (array $code) => Occupancy::factory()
                ->for(House::factory()->create(['block' => $code[0], 'number' => $code[1]]))
                ->between('2026-10-01')
                ->create())
                ->all();
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * Sesi terbuka dengan daftar hadir; setiap nominal di $amounts adalah satu rumah yang sudah dicek.
     *
     * @param  list<int>  $amounts
     */
    private function openNight(array $amounts, bool $withAttendees = true): PatrolSession
    {
        return $this->inTenant(function () use ($amounts, $withAttendees): PatrolSession {
            $session = PatrolSession::factory()->create([
                'date' => '2026-10-12',
                'patrol_group_id' => $this->group->id,
                'status' => PatrolSessionStatus::Open,
                'recorded_total' => 0,
                'submitted_at' => null,
            ]);

            if ($withAttendees) {
                $session->attendees()->attach(PatrolMember::query()->firstOrCreate(['patrol_group_id' => $this->group->id, 'name' => 'Pak Yanto']));
            }

            foreach ($amounts as $index => $amount) {
                Contribution::factory()->forOccupancy($this->occupancies[$index])->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);
            }

            return $session;
        });
    }

    private function submitOnBehalf(PatrolSession $session)
    {
        return $this->post("/griya-demo/bendahara/setoran/{$session->id}/serah");
    }

    private function auditCount(): int
    {
        return $this->inTenant(fn () => AuditLog::query()->where('action', 'patrol_session.submitted_by_treasurer')->count());
    }

    // F05-12
    public function test_treasurer_can_hand_over_a_complete_open_session_for_the_group(): void
    {
        $session = $this->openNight([20000, 28500, 0]);

        $this->submitOnBehalf($session)
            ->assertRedirect("/griya-demo/bendahara/setoran/{$session->id}")
            ->assertSessionHas('status');

        $fresh = $session->fresh();
        $this->assertSame(PatrolSessionStatus::Submitted, $fresh->status);
        $this->assertSame(48500, $fresh->recorded_total);
        $this->assertNotNull($fresh->submitted_at);

        // Jejak audit mencatat siapa yang menyerahkan, dan status sebelum serta sesudahnya.
        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'patrol_session.submitted_by_treasurer')->first());
        $this->assertNotNull($log);
        $this->assertSame($this->treasurer->id, $log->actor_id);
        $this->assertSame('open', $log->old_values['status']);
        $this->assertSame('submitted', $log->new_values['status']);
    }

    // F05-13
    public function test_session_with_unchecked_houses_cannot_be_handed_over_by_treasurer(): void
    {
        $session = $this->openNight([20000, 28500]);

        $this->submitOnBehalf($session)
            ->assertSessionHasErrors(['session' => 'Masih 1 rumah belum dicek.']);

        $this->assertSame(PatrolSessionStatus::Open, $session->fresh()->status);
        $this->assertSame(0, $this->auditCount());
    }

    // F05-14
    public function test_session_without_attendance_cannot_be_handed_over_by_treasurer(): void
    {
        $session = $this->openNight([20000, 28500, 0], withAttendees: false);

        $this->submitOnBehalf($session)
            ->assertSessionHasErrors(['session' => 'Daftar petugas hadir belum diisi.']);

        $this->assertSame(PatrolSessionStatus::Open, $session->fresh()->status);
    }

    // F05-15
    public function test_handing_over_an_already_submitted_session_is_harmless_and_not_audited_twice(): void
    {
        $session = $this->openNight([20000, 28500, 0]);

        $this->submitOnBehalf($session)->assertRedirect();
        $submittedAt = $session->fresh()->submitted_at;

        $this->travel(5)->minutes();
        $this->submitOnBehalf($session)->assertRedirect();

        $this->assertTrue($submittedAt->equalTo($session->fresh()->submitted_at));
        $this->assertSame(1, $this->auditCount());
    }

    // F05-16
    public function test_group_session_handed_over_by_treasurer_is_then_locked_for_confirmation_as_usual(): void
    {
        $session = $this->openNight([20000, 28500, 0]);
        $this->submitOnBehalf($session);

        // Sekarang bendahara bisa mengonfirmasi seperti biasa, dengan uang fisik yang diterima.
        $this->post("/griya-demo/bendahara/setoran/{$session->id}/konfirmasi", ['received_amount' => 48500])
            ->assertRedirect();

        $this->assertSame(PatrolSessionStatus::Confirmed, $session->fresh()->status);
    }
}
