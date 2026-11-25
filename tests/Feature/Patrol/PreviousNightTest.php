<?php

namespace Tests\Feature\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Sesi malam sebelumnya yang belum diserahkan (T-70, PRD F-04): kelompok pemiliknya bisa
 * melanjutkan dan menyerahkannya, walau layar "malam ini" sudah pindah ke malam berikutnya.
 */
class PreviousNightTest extends TestCase
{
    use RefreshDatabase;

    private const INPUT = '/griya-demo/ronda/input';

    private const HANDOVER = '/griya-demo/ronda/serah';

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    private PatrolSession $mondaySession;

    /** @var list<House> */
    private array $houses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Selasa 6 Okt 2026 pukul 13.00: "malam ini" sudah Selasa, sesi Senin (5 Okt) belum diserahkan.
        $this->travelTo(now()->parse('2026-10-06 13:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();

            $this->mondaySession = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->monday->id]);
            $this->mondaySession->attendees()->attach(PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id, 'name' => 'Pak Anwar']));

            $this->houses = collect(range(1, 2))->map(function (int $number): House {
                $house = House::factory()->create(['block' => 'A', 'number' => sprintf('%02d', $number)]);
                Occupancy::factory()->for($house)->between('2026-10-01')->create();

                return $house;
            })->all();
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function loginAs(PatrolGroup $group): static
    {
        auth('patrol')->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function record(PatrolSession $session, int $amount): void
    {
        $this->postJson("/griya-demo/ronda/sesi/{$session->id}/sync", [
            'entries' => [
                ['client_uuid' => (string) Str::uuid(), 'house_id' => $this->houses[0]->id, 'amount' => $amount, 'updated_at' => now()->parse('2026-10-05 21:00:00', 'Asia/Jakarta')->toIso8601String()],
                ['client_uuid' => (string) Str::uuid(), 'house_id' => $this->houses[1]->id, 'amount' => 0, 'updated_at' => now()->parse('2026-10-05 21:00:00', 'Asia/Jakarta')->toIso8601String()],
            ],
        ])->assertOk();
    }

    // F04-30
    public function test_group_can_continue_its_unfinished_previous_session(): void
    {
        $this->loginAs($this->monday);

        $this->get(self::INPUT.'?sesi='.$this->mondaySession->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patrol/Input')
                ->where('session.id', $this->mondaySession->id)
                ->where('session.date', '2026-10-05'));
    }

    // F05-11
    public function test_group_can_hand_over_its_previous_session_from_the_handover_screen(): void
    {
        $this->loginAs($this->monday);
        $this->record($this->mondaySession, 500);

        $this->get(self::HANDOVER.'?sesi='.$this->mondaySession->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patrol/Handover')
                ->where('session.id', $this->mondaySession->id)
                ->where('session.status', 'open'));

        $this->postJson("/griya-demo/ronda/sesi/{$this->mondaySession->id}/serah")
            ->assertOk()
            ->assertJsonPath('session.status', 'submitted')
            ->assertJsonPath('session.recorded_total', 500);

        $this->assertSame(PatrolSessionStatus::Submitted, $this->mondaySession->fresh()->status);
    }

    // F04-31
    public function test_other_group_cannot_open_a_previous_session_of_another_group(): void
    {
        $this->loginAs($this->tuesday);

        // Kelompok Selasa tidak punya sesi malam ini, jadi diarahkan ke daftar hadir, bukan ke sesi Senin.
        $this->get(self::INPUT.'?sesi='.$this->mondaySession->id)->assertRedirect('/griya-demo/ronda/hadir');
        $this->get(self::HANDOVER.'?sesi='.$this->mondaySession->id)->assertRedirect('/griya-demo/ronda/hadir');

        $this->postJson("/griya-demo/ronda/sesi/{$this->mondaySession->id}/serah")->assertStatus(403);
        $this->assertSame(PatrolSessionStatus::Open, $this->mondaySession->fresh()->status);
    }

    // F04-32
    public function test_without_the_parameter_the_screen_still_shows_tonight_only(): void
    {
        $this->loginAs($this->monday);

        // Kelompok Senin tidak punya sesi malam ini (Selasa), jadi layar input mengarah ke daftar hadir.
        $this->get(self::INPUT)->assertRedirect('/griya-demo/ronda/hadir');
    }
}
