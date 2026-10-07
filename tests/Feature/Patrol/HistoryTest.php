<?php

namespace Tests\Feature\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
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
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    private const HISTORY = '/griya-demo/ronda/riwayat';

    private Tenant $tenant;

    private TenantContext $context;

    /** Kelompok 1 = Senin. */
    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    private DuesType $jimpitan;

    /** @var list<Occupancy> penghuni A-01, A-02, B-01 */
    private array $occupancies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-13 20:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();

            $this->occupancies = collect([['A', '01'], ['A', '02'], ['B', '01']])->map(fn (array $code) => Occupancy::factory()
                ->for(House::factory()->create(['block' => $code[0], 'number' => $code[1]]))
                ->between('2026-10-01')
                ->create(['resident_name' => 'Penghuni Rahasia '.$code[0].$code[1], 'opening_balance' => -77000, 'opening_note' => 'Tunggakan lama', 'phone' => '081234567890']))
                ->all();
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  list<int>  $amounts  nominal untuk A-01, A-02, B-01 (sesuai urutan)
     * @param  list<string>  $attendees
     */
    private function night(PatrolGroup $group, string $date, array $amounts, array $attendees = ['Pak Anwar'], PatrolSessionStatus $status = PatrolSessionStatus::Confirmed): PatrolSession
    {
        return $this->inTenant(function () use ($group, $date, $amounts, $attendees, $status): PatrolSession {
            $session = PatrolSession::factory()->create([
                'date' => $date,
                'patrol_group_id' => $group->id,
                'status' => $status,
                'recorded_total' => array_sum($amounts),
                // Hasil pencocokan uang oleh bendahara: tidak untuk petugas.
                'received_amount' => array_sum($amounts) - 123,
                'difference' => -123,
                'difference_note' => 'Catatan selisih bendahara',
            ]);

            foreach ($attendees as $name) {
                $member = PatrolMember::query()->firstOrCreate(['patrol_group_id' => $group->id, 'name' => $name]);
                $session->attendees()->attach($member);
            }

            foreach ($amounts as $index => $amount) {
                Contribution::factory()->forOccupancy($this->occupancies[$index])->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);
            }

            return $session;
        });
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

    // F04-19
    public function test_group_sees_only_its_own_sessions_newest_first(): void
    {
        $older = $this->night($this->monday, '2026-10-05', [500, 0, 1000], ['Pak Budi', 'Pak Anwar']);
        $newer = $this->night($this->monday, '2026-10-12', [2000, 2000, 0], ['Pak Anwar'], PatrolSessionStatus::Submitted);
        $this->night($this->tuesday, '2026-10-06', [5000, 5000, 5000], ['Pak Selasa']);
        // Malam tanpa ronda tidak punya kelompok, jadi bukan riwayat siapa pun.
        $this->inTenant(fn () => PatrolSession::factory()->noSession()->create(['date' => '2026-10-07']));
        $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolSession::factory()->create(['date' => '2026-10-08']));

        $this->loginAs($this->monday);

        $this->get(self::HISTORY)->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/History')
            ->where('sessions.total', 2)
            ->has('sessions.data', 2)
            ->where('sessions.data.0.id', $newer->id)
            ->where('sessions.data.0.date', '2026-10-12')
            ->where('sessions.data.0.status', 'submitted')
            ->where('sessions.data.0.total', 4000)
            ->where('sessions.data.0.houses_paid', 2)
            ->where('sessions.data.0.houses_empty', 1)
            ->where('sessions.data.0.attendees', ['Pak Anwar'])
            ->where('sessions.data.1.id', $older->id)
            ->where('sessions.data.1.total', 1500)
            ->where('sessions.data.1.attendees', ['Pak Anwar', 'Pak Budi']));

        $this->loginAs($this->tuesday);
        $this->get(self::HISTORY)->assertInertia(fn (Assert $page) => $page
            ->where('sessions.total', 1)
            ->where('sessions.data.0.total', 15000)
            ->where('sessions.data.0.attendees', ['Pak Selasa']));
    }

    // F04-19
    public function test_group_opens_the_details_of_one_of_its_nights(): void
    {
        $session = $this->night($this->monday, '2026-10-05', [500, 0, 1000], ['Pak Budi', 'Pak Anwar']);
        $this->loginAs($this->monday);

        $this->get(self::HISTORY."/{$session->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/HistoryShow')
            ->where('session.id', $session->id)
            ->where('session.date', '2026-10-05')
            ->where('session.status', 'confirmed')
            ->where('session.total', 1500)
            ->where('session.houses_paid', 2)
            ->where('session.houses_empty', 1)
            ->where('session.attendees', ['Pak Anwar', 'Pak Budi'])
            ->has('blocks', 2)
            ->where('blocks.0.block', 'A')
            ->where('blocks.0.houses', [
                ['code' => 'A-01', 'number' => '01', 'amount' => 500],
                ['code' => 'A-02', 'number' => '02', 'amount' => 0],
            ])
            ->where('blocks.1.houses.0', ['code' => 'B-01', 'number' => '01', 'amount' => 1000]));
    }

    // F04-19, ROLE-08
    public function test_history_never_carries_balances_resident_data_or_the_treasurers_reconciliation(): void
    {
        $session = $this->night($this->monday, '2026-10-05', [500, 0, 1000]);
        $this->loginAs($this->monday);

        $pages = [
            $this->get(self::HISTORY)->assertOk()->getContent(),
            $this->get(self::HISTORY."/{$session->id}")->assertOk()->getContent(),
        ];

        foreach ($pages as $content) {
            foreach ([
                'balance', 'saldo', 'opening', 'tunggak', '77000', '77.000', 'Penghuni Rahasia', '081234567890',
                'received_amount', 'difference', 'Catatan selisih', 'pin_hash',
            ] as $private) {
                $this->assertStringNotContainsStringIgnoringCase($private, $content);
            }
        }
    }

    // ROLE-05
    public function test_group_cannot_open_another_groups_session_through_its_id(): void
    {
        $mine = $this->night($this->monday, '2026-10-05', [500, 0, 1000]);
        $theirs = $this->night($this->tuesday, '2026-10-06', [5000, 5000, 5000]);
        $noPatrol = $this->inTenant(fn () => PatrolSession::factory()->noSession()->create(['date' => '2026-10-07']));
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolSession::factory()->create());

        $this->loginAs($this->monday);

        $this->get(self::HISTORY."/{$mine->id}")->assertOk();
        $this->get(self::HISTORY."/{$theirs->id}")->assertForbidden();
        $this->get(self::HISTORY."/{$noPatrol->id}")->assertForbidden();
        $this->get(self::HISTORY."/{$foreign->id}")->assertNotFound();
        $this->get(self::HISTORY.'/999999')->assertNotFound();

        // Lewat endpoint tulis pun sesi kelompok lain tertutup.
        $this->postJson("/griya-demo/ronda/sesi/{$theirs->id}/sync", ['entries' => [[
            'client_uuid' => '00000000-0000-4000-8000-000000000001', 'house_id' => $this->occupancies[0]->house_id, 'amount' => 1, 'updated_at' => '2026-10-13T20:00:00+07:00',
        ]]])->assertForbidden();
        $this->postJson("/griya-demo/ronda/sesi/{$theirs->id}/serah")->assertForbidden();
    }

    public function test_history_is_paginated(): void
    {
        $this->inTenant(function (): void {
            foreach (range(1, 25) as $day) {
                PatrolSession::factory()->create(['date' => sprintf('2026-11-%02d', $day), 'patrol_group_id' => $this->monday->id]);
            }
        });
        $this->loginAs($this->monday);

        $this->get(self::HISTORY)->assertInertia(fn (Assert $page) => $page
            ->where('sessions.total', 25)
            ->has('sessions.data', 20)
            ->where('sessions.data.0.date', '2026-11-25')
            ->where('sessions.last_page', 2));
        $this->get(self::HISTORY.'?page=2')->assertInertia(fn (Assert $page) => $page
            ->has('sessions.data', 5)
            ->where('sessions.data.4.date', '2026-11-01'));
    }

    public function test_group_without_sessions_sees_an_empty_history(): void
    {
        $this->loginAs($this->monday);

        $this->get(self::HISTORY)->assertInertia(fn (Assert $page) => $page->where('sessions.total', 0)->where('sessions.data', []));
    }

    public function test_history_needs_a_patrol_login(): void
    {
        $session = $this->night($this->monday, '2026-10-05', [500, 0, 1000]);

        $this->get(self::HISTORY)->assertRedirect('/griya-demo/login');
        $this->get(self::HISTORY."/{$session->id}")->assertRedirect('/griya-demo/login');

        // Pengurus (guard web) bukan akun kelompok.
        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value, Role::Treasurer->value]]));
        $this->get(self::HISTORY)->assertRedirect('/griya-demo/login');
        $this->get(self::HISTORY."/{$session->id}")->assertRedirect('/griya-demo/login');
    }
}
