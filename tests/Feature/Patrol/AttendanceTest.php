<?php

namespace Tests\Feature\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const HOME = '/griya-demo/ronda';

    private const ATTENDANCE = '/griya-demo/ronda/hadir';

    private const INPUT = '/griya-demo/ronda/input';

    private Tenant $tenant;

    private TenantContext $context;

    /** Kelompok 1 = Senin. 05/10/2026 adalah hari Senin. */
    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    /** @var list<PatrolMember> */
    private array $members;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->at('2026-10-05 20:00:00');

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();

            $this->members = collect(['Pak Anwar', 'Pak Budi', 'Pak Catur'])
                ->map(fn (string $name) => PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id, 'name' => $name]))
                ->all();
            PatrolMember::factory()->create(['patrol_group_id' => $this->tuesday->id, 'name' => 'Pak Selasa']);
        });
    }

    private function at(string $localTime): void
    {
        $this->travelTo(now()->parse($localTime, 'Asia/Jakarta'));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /** HP baru: sesi browser kosong, lalu login sebagai kelompok. */
    private function loginAs(PatrolGroup $group): static
    {
        auth('patrol')->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN])
            ->assertRedirect(self::HOME);
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /**
     * @param  list<int>  $memberIds
     */
    private function start(array $memberIds)
    {
        return $this->from(self::ATTENDANCE)->post(self::ATTENDANCE, ['members' => $memberIds]);
    }

    private function sessions(): int
    {
        return $this->inTenant(fn () => PatrolSession::query()->count());
    }

    // F04-01, F04-06
    public function test_group_checks_in_on_its_duty_night_and_the_session_opens(): void
    {
        $this->loginAs($this->monday);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Home')
            ->where('tonight.date', '2026-10-05')
            ->where('tonight.weekday', 'Senin')
            ->where('tonight.duty_weekday', 'Senin')
            ->where('tonight.blocked_reason', null)
            ->where('tonight.session', null));

        $this->get(self::ATTENDANCE)->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Attendance')
            ->has('members', 3)
            ->where('members.0.name', 'Pak Anwar')
            ->where('members.0.attending', false));

        // Belum ada sesi hanya karena membuka halaman.
        $this->assertSame(0, $this->sessions());

        $this->start([$this->members[0]->id, $this->members[2]->id])
            ->assertRedirect(self::INPUT)
            ->assertSessionHas('status', 'Daftar hadir tersimpan. Selamat bertugas.');

        $session = $this->inTenant(fn () => PatrolSession::query()->sole());

        $this->assertSame('2026-10-05', $session->date->toDateString());
        $this->assertSame($this->monday->id, $session->patrol_group_id);
        $this->assertSame(PatrolSessionStatus::Open, $session->status);
        $this->assertSame($this->tenant->id, $session->tenant_id);
        $this->assertSame(['Pak Anwar', 'Pak Catur'], $this->inTenant(fn () => $session->attendees()->orderBy('name')->pluck('name')->all()));

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.session.id', $session->id)
            ->where('tonight.session.status', 'open')
            ->where('tonight.session.attendees', ['Pak Anwar', 'Pak Catur']));
    }

    // F04-02
    public function test_group_cannot_open_a_session_on_a_night_that_is_not_its_duty(): void
    {
        $this->at('2026-10-06 20:00:00');
        $this->loginAs($this->monday);

        $reason = 'Malam ini (Selasa) bukan jadwal Kelompok 1. Jadwalnya setiap Senin malam.';

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.date', '2026-10-06')
            ->where('tonight.blocked_reason', $reason)
            ->where('tonight.session', null));
        $this->get(self::ATTENDANCE)->assertInertia(fn (Assert $page) => $page->where('tonight.blocked_reason', $reason));

        $this->start([$this->members[0]->id])
            ->assertRedirect(self::ATTENDANCE)
            ->assertSessionHasErrors(['session' => $reason]);

        $this->assertSame(0, $this->sessions());
    }

    // F04-03
    public function test_another_member_on_another_phone_continues_the_same_session(): void
    {
        $this->loginAs($this->monday)->start([$this->members[0]->id])->assertRedirect(self::INPUT);
        $first = $this->inTenant(fn () => PatrolSession::query()->sole());

        // HP kedua, lewat tengah malam.
        $this->at('2026-10-06 00:40:00');
        $this->loginAs($this->monday);

        $this->get(self::ATTENDANCE)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.date', '2026-10-05')
            ->where('tonight.session.id', $first->id)
            ->where('members.0.attending', true)
            ->where('members.1.attending', false));

        $this->start([$this->members[0]->id, $this->members[1]->id])->assertRedirect(self::INPUT);

        $this->assertSame(1, $this->sessions());
        $this->assertSame(2, $this->inTenant(fn () => $first->attendees()->count()));
    }

    // F04-04, F04-05
    public function test_session_date_is_the_night_it_started_until_noon(): void
    {
        // Selasa 11.59 masih malam Senin: kelompok Senin masih bisa membuka sesi 05/10.
        $this->at('2026-10-06 11:59:00');
        $this->loginAs($this->monday)->start([$this->members[0]->id])->assertRedirect(self::INPUT);

        $this->assertSame('2026-10-05', $this->inTenant(fn () => PatrolSession::query()->sole()->date->toDateString()));

        // Selasa 12.00 sudah malam Selasa: giliran kelompok Selasa, sesi baru bertanggal 06/10.
        $this->at('2026-10-06 12:00:00');
        $this->loginAs($this->tuesday);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.date', '2026-10-06')
            ->where('tonight.blocked_reason', null)
            ->where('tonight.session', null));

        $selasa = $this->inTenant(fn () => PatrolMember::query()->where('name', 'Pak Selasa')->sole());
        $this->start([$selasa->id])->assertRedirect(self::INPUT);

        $this->assertSame(
            ['2026-10-05', '2026-10-06'],
            $this->inTenant(fn () => PatrolSession::query()->orderBy('date')->get()->map(fn (PatrolSession $s) => $s->date->toDateString())->all()),
        );
    }

    // F04-07
    public function test_starting_without_anyone_checked_is_rejected_and_opens_nothing(): void
    {
        $this->loginAs($this->monday);

        $this->start([])
            ->assertRedirect(self::ATTENDANCE)
            ->assertSessionHasErrors(['members' => 'Centang paling sedikit satu petugas yang hadir.']);
        $this->from(self::ATTENDANCE)->post(self::ATTENDANCE, [])->assertSessionHasErrors('members');
        $this->from(self::ATTENDANCE)->post(self::ATTENDANCE, ['members' => 'semua'])->assertSessionHasErrors('members');

        $this->assertSame(0, $this->sessions());
        $this->assertSame(0, DB::table('session_attendances')->count());
    }

    public function test_only_members_of_the_own_group_can_be_checked(): void
    {
        $this->loginAs($this->monday);
        $outsider = $this->inTenant(fn () => PatrolMember::query()->where('name', 'Pak Selasa')->sole());
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolMember::factory()->create());

        foreach ([[$outsider->id], [$this->members[0]->id, $foreign->id], ['abc'], [999999]] as $ids) {
            $this->start($ids)->assertSessionHasErrors();
        }

        // Daftar yang ditolak tidak meninggalkan sesi kosong.
        $this->assertSame(0, $this->sessions());
        $this->assertSame(0, DB::table('session_attendances')->count());
    }

    public function test_attendance_cannot_be_changed_after_the_report_is_handed_over(): void
    {
        $this->loginAs($this->monday)->start([$this->members[0]->id]);
        $this->inTenant(fn () => PatrolSession::query()->sole()->update(['status' => PatrolSessionStatus::Submitted]));

        $this->start([$this->members[1]->id])->assertSessionHasErrors('members');

        $this->assertSame(['Pak Anwar'], $this->inTenant(fn () => PatrolSession::query()->sole()->attendees()->pluck('name')->all()));
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page->where('tonight.session.status', 'submitted'));
    }

    public function test_night_marked_as_no_patrol_cannot_be_opened(): void
    {
        $this->inTenant(fn () => PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-10-05']));
        $this->loginAs($this->monday);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.blocked_reason', 'Malam ini sudah dicatat tidak ada ronda oleh pengurus.')
            ->where('tonight.session', null));
        $this->start([$this->members[0]->id])->assertSessionHasErrors('session');

        $this->assertSame(1, $this->sessions());
    }

    // F04-25: pagi hari sebelum pukul 12.00 masih malam sebelumnya; kelompok malam ini diberi penjelasan.
    public function test_morning_before_cutoff_explains_that_the_previous_night_still_counts(): void
    {
        // Selasa 06/10 pukul 10.00 → masih malam Senin 05/10.
        $this->at('2026-10-06 10:00:00');
        $this->loginAs($this->tuesday);

        $note = 'Sebelum pukul 12.00 masih dihitung ronda malam Senin 05/10. Kelompok 2 bisa mulai ronda malam Selasa 06/10 setelah pukul 12.00.';

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.date', '2026-10-05')
            ->where('tonight.blocked_reason', 'Malam ini (Senin) bukan jadwal Kelompok 2. Jadwalnya setiap Selasa malam.')
            ->where('tonight.night_note', $note));
        $this->get(self::ATTENDANCE)->assertInertia(fn (Assert $page) => $page->where('tonight.night_note', $note));

        // Kelompok yang memang bertugas malam itu (Senin) tidak terhalang, jadi tanpa catatan.
        $this->loginAs($this->monday);
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.blocked_reason', null)
            ->where('tonight.night_note', null));

        // Setelah pukul 12.00 malam Selasa berlaku: Kelompok 2 bisa mulai, tanpa catatan.
        $this->at('2026-10-06 12:00:00');
        $this->loginAs($this->tuesday);
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.date', '2026-10-06')
            ->where('tonight.blocked_reason', null)
            ->where('tonight.night_note', null));

        // Malam hari kelompok yang bukan jadwalnya: tetap pesan biasa, tanpa catatan pagi.
        $this->at('2026-10-06 20:00:00');
        $this->loginAs($this->monday);
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.blocked_reason', 'Malam ini (Selasa) bukan jadwal Kelompok 1. Jadwalnya setiap Senin malam.')
            ->where('tonight.night_note', null));
    }

    public function test_page_never_exposes_members_or_sessions_of_other_groups(): void
    {
        $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->tuesday->id]));
        $this->loginAs($this->monday);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('tonight.session', null)
            ->where('tonight.blocked_reason', 'Sesi ronda malam ini dipegang kelompok lain.'));

        $content = $this->get(self::ATTENDANCE)->assertOk()->getContent();
        $this->assertStringNotContainsString('Pak Selasa', $content);
        $this->assertStringNotContainsString('pin_hash', $content);
    }

    public function test_attendance_pages_need_a_patrol_login(): void
    {
        $member = $this->members[0];

        $this->get(self::ATTENDANCE)->assertRedirect('/griya-demo/login');
        $this->start([$member->id])->assertRedirect('/griya-demo/login');

        // Pengurus (guard web) bukan akun kelompok.
        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value, Role::Treasurer->value]]));
        $this->get(self::ATTENDANCE)->assertRedirect('/griya-demo/login');
        $this->start([$member->id])->assertRedirect('/griya-demo/login');

        $this->assertSame(0, $this->sessions());
    }

    public function test_patrol_login_that_expired_at_noon_cannot_check_in(): void
    {
        $this->loginAs($this->monday);

        $this->at('2026-10-06 12:00:01');
        $this->app['auth']->forgetGuards();

        $this->start([$this->members[0]->id])->assertRedirect('/griya-demo/login');
        $this->assertSame(0, $this->sessions());
    }
}
