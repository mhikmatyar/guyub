<?php

namespace Tests\Feature\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Models\Contribution;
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

class InputTest extends TestCase
{
    use RefreshDatabase;

    private const INPUT = '/griya-demo/ronda/input';

    private Tenant $tenant;

    private TenantContext $context;

    /** Kelompok 1 = Senin. 05/10/2026 adalah hari Senin. */
    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    private PatrolMember $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-05 21:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();
            $this->member = PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id, 'name' => 'Pak Anwar']);
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function house(string $block, string $number, ?string $resident = 'Penghuni', array $occupancy = []): House
    {
        return $this->inTenant(function () use ($block, $number, $resident, $occupancy): House {
            $house = House::factory()->create(['block' => $block, 'number' => $number]);

            if ($resident !== null) {
                Occupancy::factory()->for($house)->between('2026-10-01')->create(['resident_name' => $resident, ...$occupancy]);
            }

            return $house;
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

    /** Login sebagai kelompok Senin dan mulai keliling. */
    private function startPatrol(): PatrolSession
    {
        $this->loginAs($this->monday)
            ->post('/griya-demo/ronda/hadir', ['members' => [$this->member->id]])
            ->assertRedirect(self::INPUT);

        return $this->inTenant(fn () => PatrolSession::query()->sole());
    }

    private function sync(PatrolSession $session, House $house, int $amount, string $localTime = '2026-10-05 20:30:00')
    {
        return $this->postJson("/griya-demo/ronda/sesi/{$session->id}/sync", ['entries' => [[
            'client_uuid' => (string) Str::uuid(),
            'house_id' => $house->id,
            'amount' => $amount,
            'updated_at' => now()->parse($localTime, 'Asia/Jakarta')->toIso8601String(),
        ]]]);
    }

    // F04-08, F04-13
    public function test_input_screen_lists_houses_per_block_with_vacant_ones_marked(): void
    {
        $this->house('B', '01', 'Pak Dodi');
        $this->house('A', '10', 'Pak Catur');
        $this->house('A', '02', 'Pak Budi');
        $this->house('A', '01', 'Pak Anwar');
        $this->house('A', '03', null);
        // Penghuninya sudah keluar sebelum malam ini, dan penggantinya baru masuk besok.
        $moved = $this->house('B', '02', 'Pak Lama', ['ends_on' => '2026-10-04']);
        $this->inTenant(fn () => Occupancy::factory()->for($moved)->between('2026-10-06')->create(['resident_name' => 'Pak Baru']));

        $session = $this->startPatrol();

        $this->get(self::INPUT)->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Input')
            ->where('session.id', $session->id)
            ->where('session.date', '2026-10-05')
            ->where('session.status', 'open')
            ->where('session.editable', true)
            ->where('quickAmounts', [500, 1000, 2000, 5000])
            ->where('maxAmount', 10000000)
            // T-69: id perumahan untuk mencocokkan stiker QR.
            ->where('qrTenant', $this->tenant->id)
            ->has('blocks', 2)
            ->where('blocks.0.block', 'A')
            ->has('blocks.0.houses', 4)
            ->where('blocks.0.houses.0.code', 'A-01')
            ->where('blocks.0.houses.0.number', '01')
            ->where('blocks.0.houses.0.occupant', 'Pak Anwar')
            ->where('blocks.0.houses.0.amount', null)
            ->where('blocks.0.houses.1.code', 'A-02')
            ->where('blocks.0.houses.2.code', 'A-03')
            ->where('blocks.0.houses.2.occupant', null)
            // Nomor urut seperti angka: 10 setelah 03.
            ->where('blocks.0.houses.3.code', 'A-10')
            ->where('blocks.1.block', 'B')
            ->where('blocks.1.houses.0.occupant', 'Pak Dodi')
            ->where('blocks.1.houses.1.code', 'B-02')
            ->where('blocks.1.houses.1.occupant', null));
    }

    // F04-09, F04-10, F04-14, F04-15
    public function test_recorded_amounts_including_zero_come_back_on_the_screen(): void
    {
        $first = $this->house('A', '01');
        $second = $this->house('A', '02');
        $this->house('A', '03');
        $session = $this->startPatrol();

        $this->sync($session, $first, 1000)->assertOk();
        $this->sync($session, $second, 0)->assertOk();
        // Ubah 1.000 → 2.000: tetap satu catatan untuk rumah itu.
        $this->sync($session, $first, 2000, '2026-10-05 20:45:00')->assertOk()->assertJsonPath('session.recorded_total', 2000);

        $this->get(self::INPUT)->assertInertia(fn (Assert $page) => $page
            ->where('blocks.0.houses.0.amount', 2000)
            ->where('blocks.0.houses.1.amount', 0)
            ->where('blocks.0.houses.2.amount', null)
            ->where('blocks.0.houses.2.updated_at', null));

        $this->assertSame(2, $this->inTenant(fn () => Contribution::query()->count()));
    }

    // F11-07b
    public function test_quick_amount_buttons_follow_the_housing_estate_settings(): void
    {
        $this->house('A', '01');
        $this->tenant->update(['settings' => ['quick_amounts' => [500, 1000, 2000, 3000, 5000]]]);
        $this->startPatrol();

        $this->get(self::INPUT)->assertInertia(fn (Assert $page) => $page->where('quickAmounts', [500, 1000, 2000, 3000, 5000]));
    }

    // ROLE-08 (bagian layar input)
    public function test_input_screen_never_carries_balance_or_contact_data(): void
    {
        $house = $this->house('A', '01', 'Pak Anwar', ['opening_balance' => -75000, 'opening_note' => 'Tunggakan lama', 'phone' => '081234567890']);
        $session = $this->startPatrol();
        $this->sync($session, $house, 1000)->assertOk();

        $content = $this->get(self::INPUT)->assertOk()->getContent();

        foreach (['opening_balance', 'balance', 'saldo', 'obligation', 'Tunggakan lama', '75000', '081234567890', 'pin_hash'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }
    }

    public function test_input_screen_needs_tonights_own_session_with_attendance(): void
    {
        $this->house('A', '01');

        // Belum login.
        $this->get(self::INPUT)->assertRedirect('/griya-demo/login');

        // Sudah login tetapi belum absen.
        $this->loginAs($this->monday);
        $this->get(self::INPUT)->assertRedirect('/griya-demo/ronda/hadir');

        // Sesi ada tetapi belum ada yang hadir.
        $session = $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->monday->id]));
        $this->get(self::INPUT)->assertRedirect('/griya-demo/ronda/hadir');

        $this->inTenant(fn () => $session->attendees()->attach($this->member));
        $this->get(self::INPUT)->assertOk();

        // Kelompok lain tidak bisa membuka layar input malam ini.
        $this->loginAs($this->tuesday);
        $this->get(self::INPUT)->assertRedirect('/griya-demo/ronda/hadir');
    }

    public function test_input_screen_is_read_only_after_hand_over(): void
    {
        $house = $this->house('A', '01');
        $session = $this->startPatrol();
        $this->sync($session, $house, 1000)->assertOk();
        $this->inTenant(fn () => $session->update(['status' => PatrolSessionStatus::Submitted]));

        $this->get(self::INPUT)->assertInertia(fn (Assert $page) => $page
            ->where('session.status', 'submitted')
            ->where('session.editable', false)
            ->where('blocks.0.houses.0.amount', 1000));
    }

    public function test_input_screen_shows_only_houses_of_this_housing_estate(): void
    {
        $this->house('A', '01');
        $this->context->run(Tenant::factory()->create(['slug' => 'lain']), function (): void {
            $house = House::factory()->create(['block' => 'Z', 'number' => '09']);
            Occupancy::factory()->for($house)->between('2026-10-01')->create(['resident_name' => 'Orang Lain']);
        });
        $this->startPatrol();

        $response = $this->get(self::INPUT)->assertInertia(fn (Assert $page) => $page
            ->has('blocks', 1)
            ->where('blocks.0.block', 'A'));

        $this->assertStringNotContainsString('Orang Lain', $response->getContent());
    }

    public function test_home_links_to_the_input_screen_once_the_patrol_started(): void
    {
        $this->house('A', '01');
        $this->startPatrol();

        $this->get('/griya-demo/ronda')->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Home')
            ->where('tonight.session.status', 'open'));
    }
}
