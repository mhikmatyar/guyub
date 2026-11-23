<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Requests\Auth\PatrolLoginRequest;
use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PatrolLoginTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolPeriod $period;

    private PatrolGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-10-06 20:00:00');

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo']);
        $this->context = $this->app->make(TenantContext::class);

        [$this->period, $this->group] = $this->context->run($this->tenant, function (): array {
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);

            return [$period, PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create()];
        });
    }

    private function login(?int $groupId = null, string $pin = PatrolGroupFactory::DEFAULT_PIN, string $slug = 'griya-demo')
    {
        return $this->from("/{$slug}/login")->post("/{$slug}/login/kelompok", [
            'group_id' => $groupId ?? $this->group->id,
            'group_pin' => $pin,
        ]);
    }

    /** Tiru server sungguhan: tiap request memuat ulang akun dari sesi. */
    private function nextRequest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    // F01-08
    public function test_group_logs_in_and_lands_on_the_patrol_page(): void
    {
        $this->login()->assertRedirect('/griya-demo/ronda');

        $this->assertTrue(auth('patrol')->check());
        $this->assertTrue(auth('patrol')->user()->is($this->group));
        $this->assertTrue(auth('web')->guest());

        $this->nextRequest()->get('/griya-demo/ronda')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patrol/Home')
                ->where('auth.patrolGroup', ['id' => $this->group->id, 'name' => 'Kelompok 2'])
                ->where('auth.user', null)
            );
    }

    // F01-09
    public function test_wrong_group_pin_is_rejected(): void
    {
        $this->login(pin: '000000')
            ->assertRedirect('/griya-demo/login')
            ->assertSessionHasErrors(['group_pin' => 'Kelompok atau PIN salah.']);

        $this->assertTrue(auth('patrol')->guest());
    }

    public function test_group_and_pin_are_validated_with_indonesian_messages(): void
    {
        $this->from('/griya-demo/login')->post('/griya-demo/login/kelompok', [])
            ->assertSessionHasErrors(['group_id' => 'Kelompok wajib diisi.', 'group_pin' => 'PIN wajib diisi.']);

        foreach (['12345', '1234567', 'abcdef'] as $pin) {
            $this->login(pin: $pin)->assertSessionHasErrors(['group_pin' => 'PIN harus 6 angka.']);
        }

        $this->login(pin: '000000')->assertSessionMissing('_old_input.group_pin');
    }

    // F01-09, SEC-06
    public function test_sixth_wrong_attempt_is_blocked_per_group_and_ip(): void
    {
        $other = $this->context->run($this->tenant, fn () => PatrolGroup::factory()->for($this->period, 'period')->numbered(3, 3)->create());

        foreach (range(1, PatrolLoginRequest::MAX_ATTEMPTS) as $attempt) {
            $this->login(pin: '000000')->assertSessionHasErrors(['group_pin' => 'Kelompok atau PIN salah.']);
        }

        // Percobaan ke-6 diblokir walau PIN-nya benar.
        $this->login()->assertSessionHasErrors(['group_pin' => 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.']);
        $this->assertTrue(auth('patrol')->guest());

        // Kelompok lain dari HP yang sama tidak ikut terblokir.
        $this->login($other->id)->assertRedirect('/griya-demo/ronda');
        $this->post('/griya-demo/ronda/keluar');

        // Kelompok yang sama dari HP lain juga tidak terblokir.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->login()->assertRedirect('/griya-demo/ronda');
        $this->post('/griya-demo/ronda/keluar');

        // Setelah 5 menit, HP pertama bisa mencoba lagi.
        $this->travel(PatrolLoginRequest::DECAY_SECONDS + 1)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->login()->assertRedirect('/griya-demo/ronda');
    }

    // F01-10
    public function test_login_page_lists_only_groups_of_the_active_period_of_this_housing_estate(): void
    {
        $this->context->run($this->tenant, function (): void {
            PatrolGroup::factory()->for($this->period, 'period')->numbered(1, 1)->create();

            $inactive = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31', 'is_active' => false]);
            PatrolGroup::factory()->for($inactive, 'period')->numbered(5, 5)->create();

            $past = PatrolPeriod::factory()->create(['starts_on' => '2026-07-01', 'ends_on' => '2026-09-30']);
            PatrolGroup::factory()->for($past, 'period')->numbered(6, 6)->create();

            $future = PatrolPeriod::factory()->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-03-31']);
            PatrolGroup::factory()->for($future, 'period')->numbered(7, 0)->create();
        });

        $this->context->run(Tenant::factory()->create(['slug' => 'perumahan-lain']), function (): void {
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            PatrolGroup::factory()->for($period, 'period')->numbered(4, 4)->create();
        });

        $this->get('/griya-demo/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('groups', [
                    ['id' => PatrolGroup::withoutGlobalScopes()->where('number', 1)->value('id'), 'name' => 'Kelompok 1', 'weekday' => 'Senin'],
                    ['id' => $this->group->id, 'name' => 'Kelompok 2', 'weekday' => 'Selasa'],
                ])
            );
    }

    // F01-10
    public function test_groups_outside_the_active_period_or_housing_estate_cannot_log_in(): void
    {
        $past = $this->context->run($this->tenant, function (): PatrolGroup {
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-07-01', 'ends_on' => '2026-09-30']);

            return PatrolGroup::factory()->for($period, 'period')->numbered(6, 6)->create();
        });

        Tenant::factory()->create(['slug' => 'perumahan-lain']);

        $this->login($past->id)->assertSessionHasErrors(['group_pin' => 'Kelompok atau PIN salah.']);
        $this->login(slug: 'perumahan-lain')->assertSessionHasErrors(['group_pin' => 'Kelompok atau PIN salah.']);
        $this->login(999999)->assertSessionHasErrors(['group_pin' => 'Kelompok atau PIN salah.']);

        $this->assertTrue(auth('patrol')->guest());
    }

    // F01-11
    public function test_patrol_login_ends_at_noon_the_next_day(): void
    {
        $this->login()->assertRedirect('/griya-demo/ronda');

        $this->travelTo('2026-10-07 02:30:00');
        $this->nextRequest()->get('/griya-demo/ronda')->assertOk();

        $this->travelTo('2026-10-07 11:59:00');
        $this->nextRequest()->get('/griya-demo/ronda')->assertOk();

        $this->travelTo('2026-10-07 12:00:00');
        $this->nextRequest()->get('/griya-demo/ronda')
            ->assertRedirect('/griya-demo/login')
            ->assertSessionHas('status', 'Sesi ronda sudah berakhir. Silakan masuk lagi.');

        $this->assertTrue(auth('patrol')->guest());
        $this->nextRequest()->get('/griya-demo/ronda')->assertRedirect('/griya-demo/login');
    }

    // F01-11
    public function test_expiry_is_the_next_cutoff_hour_in_the_housing_estate_timezone(): void
    {
        $this->context->set($this->tenant);

        $expiry = fn (string $now) => PatrolAccess::expiresAt(now()->parse($now))->format('Y-m-d H:i');

        $this->assertSame('2026-10-07 12:00', $expiry('2026-10-06 20:00:00'));
        $this->assertSame('2026-10-07 12:00', $expiry('2026-10-07 00:30:00'));
        $this->assertSame('2026-10-07 12:00', $expiry('2026-10-07 11:59:59'));
        $this->assertSame('2026-10-08 12:00', $expiry('2026-10-07 12:00:00'));
    }

    // F01-12
    public function test_changing_the_group_pin_rejects_the_old_pin_and_ends_existing_logins(): void
    {
        $this->login()->assertRedirect('/griya-demo/ronda');

        $this->context->run($this->tenant, fn () => $this->group->update(['pin_hash' => '654321']));

        // HP yang masih login dengan PIN lama dikeluarkan pada request berikutnya.
        $this->nextRequest()->get('/griya-demo/ronda')->assertRedirect('/griya-demo/login');
        $this->assertTrue(auth('patrol')->guest());

        $this->nextRequest()->login()->assertSessionHasErrors(['group_pin' => 'Kelompok atau PIN salah.']);
        $this->nextRequest()->login(pin: '654321')->assertRedirect('/griya-demo/ronda');
    }

    public function test_guests_cannot_open_patrol_pages(): void
    {
        $this->get('/griya-demo/ronda')->assertRedirect('/griya-demo/login');
        $this->post('/griya-demo/ronda/keluar')->assertRedirect('/griya-demo/login');
        $this->getJson('/griya-demo/ronda')->assertUnauthorized();
    }

    // ROLE-03 (area bendahara & admin; area laporan menyusul saat route-nya dibuat)
    public function test_group_account_cannot_open_staff_areas(): void
    {
        $this->login();

        $this->nextRequest()->get('/griya-demo/bendahara')->assertRedirect('/griya-demo/login');
        $this->nextRequest()->get('/griya-demo/admin')->assertRedirect('/griya-demo/login');
        $this->nextRequest()->post('/griya-demo/logout')->assertRedirect('/griya-demo/login');

        // Login kelompoknya sendiri tidak terganggu.
        $this->nextRequest()->get('/griya-demo/ronda')->assertOk();
    }

    public function test_staff_account_cannot_open_patrol_pages(): void
    {
        $staff = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value, Role::Treasurer->value]]);

        $this->actingAs($staff)->get('/griya-demo/ronda')->assertRedirect('/griya-demo/login');
    }

    public function test_group_and_staff_logins_on_the_same_phone_are_independent(): void
    {
        User::factory()->forTenant($this->tenant)->treasurer()->create(['phone' => '081234567890']);

        $this->login()->assertRedirect('/griya-demo/ronda');
        $this->nextRequest()->post('/griya-demo/login', ['phone' => '081234567890', 'pin' => UserFactory::DEFAULT_PIN])
            ->assertRedirect('/griya-demo/bendahara');

        // Pengurus keluar: akun kelompok tetap masuk.
        $this->nextRequest()->post('/griya-demo/logout')->assertRedirect('/griya-demo/login');
        $this->nextRequest()->get('/griya-demo/ronda')->assertOk();
        $this->nextRequest()->get('/griya-demo/bendahara')->assertRedirect('/griya-demo/login');

        // Kelompok keluar.
        $this->nextRequest()->post('/griya-demo/ronda/keluar')->assertRedirect('/griya-demo/login');
        $this->nextRequest()->get('/griya-demo/ronda')->assertRedirect('/griya-demo/login');
    }

    public function test_group_login_is_not_valid_in_another_housing_estate(): void
    {
        Tenant::factory()->create(['slug' => 'perumahan-lain']);
        $this->login();

        $this->nextRequest()->get('/perumahan-lain/ronda')->assertRedirect('/perumahan-lain/login');
    }

    // SEC-03
    public function test_group_pin_is_never_sent_to_the_browser(): void
    {
        $loginPage = $this->get('/griya-demo/login');

        $this->login();
        $patrolPage = $this->nextRequest()->get('/griya-demo/ronda');

        foreach ([$loginPage, $patrolPage] as $response) {
            $this->assertStringNotContainsString('pin_hash', $response->getContent());
            $this->assertStringNotContainsString($this->group->pin_hash, $response->getContent());
        }
    }

    public function test_tautan_stiker_yang_dibuka_tanpa_login_kembali_ke_rumah_itu_setelah_masuk(): void
    {
        $this->get('/griya-demo/ronda/input?rumah=A-01&p=1')->assertRedirect('/griya-demo/login');

        $this->login()->assertRedirect('/griya-demo/ronda/input?rumah=A-01&p=1');
    }

    public function test_permintaan_selain_get_tidak_dijadikan_tujuan_setelah_masuk(): void
    {
        $this->post('/griya-demo/ronda/hadir', [])->assertRedirect('/griya-demo/login');

        $this->login()->assertRedirect('/griya-demo/ronda');
    }

    public function test_tujuan_di_luar_ronda_perumahan_ini_diabaikan(): void
    {
        $this->withSession(['patrol.intended' => '/perumahan-lain/ronda/input?rumah=A-01'])
            ->login()
            ->assertRedirect('/griya-demo/ronda');
    }

    public function test_sesi_hilang_di_hp_yang_pernah_masuk_menampilkan_pesan_berakhir(): void
    {
        $this->login()->assertRedirect('/griya-demo/ronda');

        // Sesi dihapus dari penyimpanan (mis. kedaluwarsa); penanda di HP masih ada.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withCookie(PatrolAccess::REMEMBER_COOKIE, '1')
            ->get('/griya-demo/ronda')
            ->assertRedirect('/griya-demo/login')
            ->assertSessionHas('status', 'Sesi ronda sudah berakhir. Silakan masuk lagi.');
    }

    public function test_tamu_yang_belum_pernah_masuk_tidak_diberi_pesan_berakhir(): void
    {
        $this->get('/griya-demo/ronda')
            ->assertRedirect('/griya-demo/login')
            ->assertSessionMissing('status');
    }
}
