<?php

namespace Tests\Feature\Staff;

use App\Enums\PatrolSessionStatus;
use App\Models\AuditLog;
use App\Models\CashTransaction;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PatrolNightTest extends TestCase
{
    use RefreshDatabase;

    private const SUBSTITUTE = '/griya-demo/malam/pengganti';

    private const NO_SESSION = '/griya-demo/malam/tidak-ada-sesi';

    private const DEPOSITS = '/griya-demo/bendahara/setoran';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    /** Kelompok 1 = Senin (jadwal malam ini). */
    private PatrolGroup $monday;

    /** Kelompok 2 = Selasa (pengganti). */
    private PatrolGroup $tuesday;

    private PatrolMember $tuesdayMember;

    private Occupancy $occupancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Senin malam, 12 Okt 2026.
        $this->travelTo(now()->parse('2026-10-12 20:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-05']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $this->inTenant(function (): void {
            DuesRate::factory()->for(DuesType::jimpitan(), 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();
            PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id, 'name' => 'Pak Senin']);
            $this->tuesdayMember = PatrolMember::factory()->create(['patrol_group_id' => $this->tuesday->id, 'name' => 'Pak Selasa']);
            $this->occupancy = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '01']))->between('2026-10-05')->create();
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function substitute(mixed $groupId): TestResponse
    {
        return $this->from(self::DEPOSITS)->post(self::SUBSTITUTE, ['group_id' => $groupId]);
    }

    private function noSession(mixed $date, mixed $reason = 'Hujan deras'): TestResponse
    {
        return $this->from(self::DEPOSITS)->post(self::NO_SESSION, ['date' => $date, 'reason' => $reason]);
    }

    private function sessionOn(string $date): ?PatrolSession
    {
        return $this->inTenant(fn () => PatrolSession::query()->whereDate('date', $date)->first());
    }

    /** HP petugas: browser lain, masuk sebagai kelompok. */
    private function onPhoneOf(PatrolGroup $group): static
    {
        auth()->logout();
        auth('patrol')->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();

        return $this;
    }

    // F04-20
    public function test_treasurer_opens_a_substitute_session_and_that_group_can_fill_it(): void
    {
        $this->substitute($this->tuesday->id)->assertRedirect(self::DEPOSITS)->assertSessionHas('status');

        $session = $this->sessionOn('2026-10-12');
        $this->assertSame(PatrolSessionStatus::Open, $session->status);
        $this->assertSame($this->tuesday->id, $session->patrol_group_id);

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'patrol_session.substitute_opened')->sole());
        $this->assertSame($this->treasurer->id, $log->actor_id);
        $this->assertSame('Kelompok 2', $log->new_values['group']);

        // Halaman login langsung menyorot kelompok pemegang sesi malam ini.
        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/login')->assertInertia(fn (Assert $page) => $page->where('tonightGroupId', $this->tuesday->id));

        // Kelompok pengganti: absen dulu, lalu bisa mencatat pada sesi yang sama.
        $this->onPhoneOf($this->tuesday);
        $this->get('/griya-demo/ronda')->assertInertia(fn (Assert $page) => $page
            ->where('tonight.blocked_reason', null)
            ->where('tonight.session.id', $session->id)
            ->where('tonight.session.attendees', []));
        $this->get('/griya-demo/ronda/input')->assertRedirect('/griya-demo/ronda/hadir');
        $this->post('/griya-demo/ronda/hadir', ['members' => [$this->tuesdayMember->id]])->assertRedirect('/griya-demo/ronda/input');
        $this->get('/griya-demo/ronda/input')->assertInertia(fn (Assert $page) => $page->component('Patrol/Input')->where('session.id', $session->id));

        $this->assertSame(1, $this->inTenant(fn () => PatrolSession::query()->count()));

        // Kelompok yang jadwalnya malam ini tidak lagi bisa membuka sesi.
        $this->onPhoneOf($this->monday);
        $this->get('/griya-demo/ronda')->assertInertia(fn (Assert $page) => $page
            ->where('tonight.session', null)
            ->where('tonight.blocked_reason', 'Sesi ronda malam ini dipegang kelompok lain.'));
    }

    public function test_substitute_is_rejected_when_the_night_is_taken_or_the_group_is_not_scheduled(): void
    {
        $this->substitute(null)->assertSessionHasErrors('group_id');
        $this->substitute('dua')->assertSessionHasErrors('group_id');
        $this->substitute(999999)->assertNotFound();

        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolGroup::factory()->create());
        $this->substitute($foreign->id)->assertNotFound();

        // Kelompok dari periode jadwal yang sudah tidak berlaku.
        $old = $this->inTenant(fn () => PatrolGroup::factory()
            ->for(PatrolPeriod::factory()->create(['starts_on' => '2026-07-01', 'ends_on' => '2026-09-30', 'is_active' => false]), 'period')
            ->numbered(3, 3)->create());
        $this->substitute($old->id)->assertSessionHasErrors('group_id');
        $this->assertNull($this->sessionOn('2026-10-12'));

        // Malam ini sudah punya sesi (dibuka kelompok yang bertugas).
        $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-10-12', 'patrol_group_id' => $this->monday->id]));
        $this->substitute($this->tuesday->id)->assertSessionHasErrors('group_id');
        $this->assertSame($this->monday->id, $this->sessionOn('2026-10-12')->patrol_group_id);
    }

    // F04-21
    public function test_no_session_is_recorded_with_its_reason_and_dues_keep_running(): void
    {
        $before = $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancy, '2026-10-12')->balance);

        $this->noSession('2026-10-12', '  Hujan deras sampai pagi  ')->assertRedirect(self::DEPOSITS)->assertSessionHas('status');

        $session = $this->sessionOn('2026-10-12');
        $this->assertSame(PatrolSessionStatus::NoSession, $session->status);
        $this->assertNull($session->patrol_group_id);
        $this->assertSame('Hujan deras sampai pagi', $session->no_session_reason);
        $this->assertSame(0, $session->recorded_total);

        // Kewajiban rumah tetap berjalan: 8 hari (5–12 Okt) × Rp 500, tanpa setoran; kas tidak tersentuh.
        $after = $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancy, '2026-10-12')->balance);
        $this->assertSame(-4000, $after);
        $this->assertSame($before, $after);
        $this->assertSame(0, $this->inTenant(fn () => CashTransaction::query()->count()));

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'patrol_session.no_session_recorded')->sole());
        $this->assertSame($this->treasurer->id, $log->actor_id);
        $this->assertSame('Hujan deras sampai pagi', $log->new_values['reason']);

        // Petugas yang bertugas malam itu tidak bisa membuka sesi.
        $this->onPhoneOf($this->monday);
        $this->get('/griya-demo/ronda')->assertInertia(fn (Assert $page) => $page
            ->where('tonight.blocked_reason', 'Malam ini sudah dicatat tidak ada ronda oleh pengurus.'));
        $this->post('/griya-demo/ronda/hadir', ['members' => [1]])->assertSessionHasErrors('session');
    }

    public function test_missed_past_night_can_be_explained_later(): void
    {
        $this->noSession('2026-10-08', 'Petugas berhalangan')->assertSessionHasNoErrors();

        $this->assertSame(PatrolSessionStatus::NoSession, $this->sessionOn('2026-10-08')->status);
    }

    // F04-22
    public function test_no_session_without_reason_is_rejected(): void
    {
        foreach ([null, '', '   '] as $reason) {
            $this->noSession('2026-10-12', $reason)->assertSessionHasErrors('reason');
        }

        $this->noSession('2026-10-12', str_repeat('a', 256))->assertSessionHasErrors('reason');

        $this->assertNull($this->sessionOn('2026-10-12'));
    }

    // F04-23
    public function test_no_session_is_rejected_when_the_night_already_has_a_session(): void
    {
        $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-10-12', 'patrol_group_id' => $this->monday->id]));
        $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-10-10', 'patrol_group_id' => $this->monday->id, 'status' => PatrolSessionStatus::Confirmed]));
        $this->inTenant(fn () => PatrolSession::factory()->noSession('Hujan')->create(['date' => '2026-10-09']));

        foreach (['2026-10-12', '2026-10-10', '2026-10-09'] as $date) {
            $this->noSession($date, 'Alasan baru')->assertSessionHasErrors('date');
        }

        $this->assertSame(PatrolSessionStatus::Open, $this->sessionOn('2026-10-12')->status);
        $this->assertSame(PatrolSessionStatus::Confirmed, $this->sessionOn('2026-10-10')->status);
        $this->assertSame('Hujan', $this->sessionOn('2026-10-09')->no_session_reason);
        $this->assertSame(3, $this->inTenant(fn () => PatrolSession::query()->count()));
    }

    public function test_no_session_date_must_be_a_past_or_current_night_since_go_live(): void
    {
        // Besok malam belum tiba; 4 Okt sebelum mulai pakai (5 Okt).
        foreach (['2026-10-13', '2026-10-04', '12/10/2026', 'kemarin', null] as $date) {
            $this->noSession($date)->assertSessionHasErrors('date');
        }

        // Selasa dini hari masih malam Senin: 13 Okt tetap belum tiba, 12 Okt boleh.
        $this->travelTo(now()->parse('2026-10-13 03:00:00', 'Asia/Jakarta'));
        $this->noSession('2026-10-13')->assertSessionHasErrors('date');
        $this->noSession('2026-10-12')->assertSessionHasNoErrors();

        $this->assertSame(1, $this->inTenant(fn () => PatrolSession::query()->count()));
    }

    public function test_overview_lists_tonight_missed_nights_and_recorded_no_session_nights(): void
    {
        $this->inTenant(function (): void {
            PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->monday->id, 'status' => PatrolSessionStatus::Confirmed]);
            PatrolSession::factory()->create(['date' => '2026-10-06', 'patrol_group_id' => $this->tuesday->id, 'status' => PatrolSessionStatus::Submitted]);
            PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-10-07']);
        });

        $this->get(self::DEPOSITS)->assertInertia(fn (Assert $page) => $page
            ->where('nights.tonight.date', '2026-10-12')
            ->where('nights.tonight.status', 'none')
            ->where('nights.tonight.scheduled_group', 'Kelompok 1')
            // Sejak mulai pakai (5 Okt), terbaru dulu; malam ini tidak dihitung terlewat.
            ->where('nights.missed', ['2026-10-11', '2026-10-10', '2026-10-09', '2026-10-08'])
            ->where('nights.noSession', [['date' => '2026-10-07', 'reason' => 'Hujan deras']])
            ->has('nights.groups', 2)
            ->where('nights.groups.0.name', 'Kelompok 1')
            ->where('nights.groups.0.scheduled', true)
            ->where('nights.groups.1.scheduled', false));

        $this->substitute($this->tuesday->id);

        $this->get(self::DEPOSITS)->assertInertia(fn (Assert $page) => $page
            ->where('nights.tonight.status', 'open')
            ->where('nights.tonight.group', 'Kelompok 2')
            ->where('nights.tonight.substitute', true));
    }

    public function test_admin_can_do_both_and_sees_the_overview_but_others_cannot(): void
    {
        $admin = User::factory()->forTenant($this->tenant)->create();

        auth()->logout();
        $this->flushSession();
        $this->actingAs($admin);

        $this->get('/griya-demo/admin')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Home')
            ->where('nights.tonight.status', 'none')
            ->has('nights.missed', 7));
        $this->from('/griya-demo/admin')->post(self::NO_SESSION, ['date' => '2026-10-11', 'reason' => 'Hujan'])->assertRedirect('/griya-demo/admin');
        $this->from('/griya-demo/admin')->post(self::SUBSTITUTE, ['group_id' => $this->tuesday->id])->assertRedirect('/griya-demo/admin')->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant(fn () => PatrolSession::query()->count()));

        // Akun kelompok dan tamu tidak punya akses.
        $this->onPhoneOf($this->monday);
        $this->post(self::NO_SESSION, ['date' => '2026-10-10', 'reason' => 'Hujan'])->assertRedirect('/griya-demo/login');
        $this->post(self::SUBSTITUTE, ['group_id' => $this->monday->id])->assertRedirect('/griya-demo/login');

        $this->assertSame(2, $this->inTenant(fn () => PatrolSession::query()->count()));
    }
}
