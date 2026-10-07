<?php

namespace Tests\Feature\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
use App\Models\CashTransaction;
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
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HandoverTest extends TestCase
{
    use RefreshDatabase;

    private const HANDOVER = '/griya-demo/ronda/serah';

    private const DONE = '/griya-demo/ronda/selesai';

    private Tenant $tenant;

    private TenantContext $context;

    /** Kelompok 1 = Senin. 05/10/2026 adalah hari Senin. */
    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    private PatrolSession $session;

    /** @var list<House> A-01 .. A-05, semuanya berpenghuni */
    private array $houses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-05 22:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();

            $this->session = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->monday->id]);
            $this->session->attendees()->attach(PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id, 'name' => 'Pak Anwar']));
            $this->session->attendees()->attach(PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id, 'name' => 'Pak Budi']));

            $this->houses = collect(range(1, 5))->map(function (int $number): House {
                $house = House::factory()->create(['block' => 'A', 'number' => sprintf('%02d', $number)]);
                Occupancy::factory()->for($house)->between('2026-10-01')->create();

                return $house;
            })->all();

            // Rumah tanpa penghuni tidak perlu dicek.
            House::factory()->create(['block' => 'B', 'number' => '01']);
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

    /**
     * @param  array<int, int>  $amounts  indeks rumah → nominal
     */
    private function record(array $amounts)
    {
        return $this->postJson("/griya-demo/ronda/sesi/{$this->session->id}/sync", [
            'entries' => collect($amounts)->map(fn (int $amount, int $index) => [
                'client_uuid' => (string) Str::uuid(),
                'house_id' => $this->houses[$index]->id,
                'amount' => $amount,
                'updated_at' => now()->parse('2026-10-05 21:00:00', 'Asia/Jakarta')->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    private function submit(?PatrolSession $session = null)
    {
        return $this->postJson('/griya-demo/ronda/sesi/'.($session ?? $this->session)->id.'/serah');
    }

    // F05-01
    public function test_complete_session_is_handed_over(): void
    {
        $this->loginAs($this->monday);
        $this->record([0 => 500, 1 => 1000, 2 => 0, 3 => 2000, 4 => 0])->assertOk();

        $this->submit()
            ->assertOk()
            ->assertJsonPath('session.id', $this->session->id)
            ->assertJsonPath('session.status', 'submitted')
            ->assertJsonPath('session.recorded_total', 3500)
            ->assertJsonPath('session.houses_paid', 3)
            ->assertJsonPath('session.houses_empty', 2);

        $session = $this->session->fresh();

        $this->assertSame(PatrolSessionStatus::Submitted, $session->status);
        $this->assertSame(3500, $session->recorded_total);
        $this->assertSame('2026-10-05 22:00', $session->submitted_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // Belum ada uang masuk kas: itu terjadi saat bendahara mengonfirmasi.
        $this->assertSame(0, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertNull($session->confirmed_at);
    }

    // F05-01
    public function test_handing_over_twice_is_harmless(): void
    {
        $this->loginAs($this->monday);
        $this->record([0 => 500, 1 => 0, 2 => 0, 3 => 0, 4 => 0]);

        $this->submit()->assertOk();
        $submittedAt = $this->session->fresh()->submitted_at;

        $this->travel(5)->minutes();
        $this->submit()->assertOk()->assertJsonPath('session.status', 'submitted')->assertJsonPath('session.recorded_total', 500);

        $this->assertTrue($submittedAt->equalTo($this->session->fresh()->submitted_at));

        // Setelah dikonfirmasi bendahara pun kiriman ulang tidak mengubah apa-apa.
        $this->inTenant(fn () => $this->session->update(['status' => PatrolSessionStatus::Confirmed]));
        $this->submit()->assertOk()->assertJsonPath('session.status', 'confirmed');
    }

    // F05-02
    public function test_session_with_unchecked_houses_cannot_be_handed_over(): void
    {
        $this->loginAs($this->monday);
        $this->record([0 => 500, 1 => 0])->assertOk();

        $this->submit()
            ->assertStatus(422)
            ->assertJsonPath('message', 'Masih 3 rumah belum dicek.')
            ->assertJsonPath('unchecked', 3);

        $this->assertSame(PatrolSessionStatus::Open, $this->session->fresh()->status);
        $this->assertNull($this->session->fresh()->submitted_at);

        // Layar serah terima membawa data yang sama, sehingga tombolnya bisa menjelaskan kekurangannya.
        $this->get(self::HANDOVER)->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Handover')
            ->where('session.status', 'open')
            ->where('attendees', ['Pak Anwar', 'Pak Budi'])
            ->where('blocks.0.houses.0.amount', 500)
            ->where('blocks.0.houses.1.amount', 0)
            ->where('blocks.0.houses.2.amount', null));
    }

    // F05-02
    public function test_house_that_became_vacant_or_occupied_follows_the_session_night(): void
    {
        $this->inTenant(function (): void {
            // Sudah keluar sebelum malam ini: tidak perlu dicek.
            $left = House::factory()->create(['block' => 'C', 'number' => '01']);
            Occupancy::factory()->for($left)->between('2026-09-01', '2026-10-04')->create();
            // Baru masuk besok: belum perlu dicek malam ini.
            $next = House::factory()->create(['block' => 'C', 'number' => '02']);
            Occupancy::factory()->for($next)->between('2026-10-06')->create();
        });

        $this->loginAs($this->monday);
        $this->record([0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0]);

        $this->submit()->assertOk()->assertJsonPath('session.houses_empty', 5);
    }

    // F05-03
    public function test_officer_cannot_change_amounts_after_handing_over(): void
    {
        $this->loginAs($this->monday);
        $this->record([0 => 500, 1 => 0, 2 => 0, 3 => 0, 4 => 0]);
        $this->submit()->assertOk();

        $this->record([0 => 2000])
            ->assertStatus(409)
            ->assertJsonPath('locked', true)
            ->assertJsonPath('message', 'Laporan malam ini sudah diserahkan, jadi catatan tidak bisa diubah lagi.');

        $this->assertSame(500, $this->inTenant(fn () => Contribution::query()->where('house_id', $this->houses[0]->id)->sole()->amount));
        $this->assertSame(500, $this->session->fresh()->recorded_total);

        // Daftar hadir ikut terkunci, dan layar input menjadi baca-saja.
        $member = $this->inTenant(fn () => PatrolMember::query()->where('name', 'Pak Anwar')->sole());
        $this->from('/griya-demo/ronda/hadir')->post('/griya-demo/ronda/hadir', ['members' => [$member->id]])->assertSessionHasErrors('members');
        $this->get('/griya-demo/ronda/input')->assertInertia(fn (Assert $page) => $page->where('session.editable', false));
    }

    // F13-13
    public function test_confirmation_screen_carries_the_totals_of_the_night(): void
    {
        $this->loginAs($this->monday);
        $this->record([0 => 500, 1 => 1000, 2 => 0, 3 => 2000, 4 => 0]);
        $this->submit()->assertOk();

        $this->get(self::DONE)->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Done')
            ->where('session.status', 'submitted')
            ->where('session.editable', false)
            ->where('session.date', '2026-10-05')
            ->where('attendees', ['Pak Anwar', 'Pak Budi'])
            ->has('blocks', 2)
            ->where('blocks.0.houses.3.amount', 2000)
            ->where('blocks.1.houses.0.occupant', null));

        $this->get('/griya-demo/ronda')->assertInertia(fn (Assert $page) => $page->where('tonight.session.status', 'submitted'));
    }

    // ROLE-08 (bagian serah terima)
    public function test_handover_screens_never_carry_balance_data(): void
    {
        $this->inTenant(fn () => Occupancy::query()->where('house_id', $this->houses[0]->id)->update(['opening_balance' => -75000, 'opening_note' => 'Tunggakan lama']));
        $this->loginAs($this->monday);
        $this->record([0 => 500, 1 => 0, 2 => 0, 3 => 0, 4 => 0]);

        $pages = [$this->get(self::HANDOVER)->assertOk()->getContent()];
        $pages[] = $this->submit()->assertOk()->getContent();
        $pages[] = $this->get(self::DONE)->assertOk()->getContent();

        foreach ($pages as $content) {
            // "saldo_kas" (saldo kas perumahan, informasi umum) boleh ada di layar konfirmasi; saldo penghuni tidak.
            foreach (['opening_balance', 'balance', 'Tunggakan lama', '75000', '75.000', 'tunggak', 'pin_hash'] as $secret) {
                $this->assertStringNotContainsString($secret, $content);
            }
        }
    }

    // ROLE-05 (bagian serah terima)
    public function test_a_group_cannot_hand_over_another_groups_session(): void
    {
        $this->loginAs($this->monday);
        $this->record([0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0]);

        $this->loginAs($this->tuesday);
        $this->submit()->assertForbidden();
        $this->get(self::HANDOVER)->assertRedirect('/griya-demo/ronda/hadir');
        $this->get(self::DONE)->assertRedirect('/griya-demo/ronda/hadir');

        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolSession::factory()->create());
        $this->submit($foreign)->assertNotFound();

        $this->assertSame(PatrolSessionStatus::Open, $this->session->fresh()->status);
    }

    public function test_handover_needs_a_patrol_login_and_attendance(): void
    {
        $this->submit()->assertUnauthorized();
        $this->get(self::HANDOVER)->assertRedirect('/griya-demo/login');
        $this->get(self::DONE)->assertRedirect('/griya-demo/login');

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value, Role::Treasurer->value]]));
        $this->submit()->assertUnauthorized();

        // Sesi tanpa daftar hadir tidak bisa diserahkan.
        $this->inTenant(fn () => $this->session->attendees()->detach());
        $this->loginAs($this->monday);
        $this->record([0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0]);
        $this->submit()->assertStatus(422)->assertJsonPath('message', 'Daftar petugas hadir belum diisi.');
        $this->get(self::HANDOVER)->assertRedirect('/griya-demo/ronda/hadir');

        $this->assertSame(PatrolSessionStatus::Open, $this->session->fresh()->status);
    }

    public function test_a_night_marked_as_no_patrol_cannot_be_handed_over(): void
    {
        $this->loginAs($this->monday);
        $this->inTenant(fn () => $this->session->update(['status' => PatrolSessionStatus::NoSession]));

        $this->submit()->assertStatus(422);

        $this->assertSame(PatrolSessionStatus::NoSession, $this->session->fresh()->status);
    }
}
