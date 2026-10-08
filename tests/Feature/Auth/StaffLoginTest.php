<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Requests\Auth\StaffLoginRequest;
use App\Models\Tenant;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '081234567890';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo']);
    }

    /**
     * @param  list<Role>  $roles
     */
    private function staff(array $roles = [Role::Treasurer], array $attributes = [], ?Tenant $tenant = null): User
    {
        return User::factory()->forTenant($tenant ?? $this->tenant)->create([
            'phone' => self::PHONE,
            'roles' => array_map(fn (Role $role) => $role->value, $roles),
            ...$attributes,
        ]);
    }

    private function login(string $phone = self::PHONE, string $pin = UserFactory::DEFAULT_PIN, string $slug = 'griya-demo')
    {
        return $this->from("/{$slug}/login")->post("/{$slug}/login", ['phone' => $phone, 'pin' => $pin]);
    }

    public function test_login_page_shows_the_housing_estate_name(): void
    {
        $this->get('/griya-demo/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('tenant.name', 'Griya Demo')
                ->where('tenant.slug', 'griya-demo')
                ->where('auth.user', null)
            );
    }

    // F01-01
    public function test_treasurer_logs_in_and_lands_on_the_treasurer_home(): void
    {
        $this->travelTo('2026-10-06 19:30:00');
        $user = $this->staff([Role::Treasurer]);

        $this->login()->assertRedirect('/griya-demo/bendahara');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('2026-10-06 19:30:00', $user->fresh()->last_login_at->format('Y-m-d H:i:s'));
    }

    // F01-01
    public function test_admin_logs_in_and_lands_on_the_admin_home(): void
    {
        $this->staff([Role::Admin]);

        $this->login()->assertRedirect('/griya-demo/admin');
    }

    public function test_phone_number_is_accepted_in_common_formats(): void
    {
        $this->staff();

        foreach (['+62 812-3456-7890', '6281234567890', '81234567890', '0812 3456 7890'] as $typed) {
            $this->login($typed)->assertRedirect('/griya-demo/bendahara');
            $this->post('/griya-demo/logout');
        }
    }

    // F01-02
    public function test_wrong_pin_is_rejected_with_a_generic_message(): void
    {
        $this->staff();

        $this->login(pin: '000000')
            ->assertRedirect('/griya-demo/login')
            ->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);

        $this->assertGuest();
    }

    // F01-02
    public function test_unknown_phone_gets_the_same_message_as_a_wrong_pin(): void
    {
        $this->staff();

        $this->login('089999999999')->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);

        $this->assertGuest();
    }

    // F01-03
    public function test_empty_fields_are_rejected_with_indonesian_messages(): void
    {
        $this->staff();

        $this->login('', '')->assertSessionHasErrors([
            'phone' => 'Nomor HP wajib diisi.',
            'pin' => 'PIN wajib diisi.',
        ]);

        $this->assertGuest();
    }

    // F01-03
    public function test_pin_must_be_exactly_six_digits(): void
    {
        $this->staff();

        foreach (['12345', '1234567', 'abcdef', '12 456'] as $pin) {
            $this->login(pin: $pin)->assertSessionHasErrors(['pin' => 'PIN harus 6 angka.']);
        }

        $this->assertGuest();
    }

    // F01-04
    public function test_inactive_account_cannot_log_in(): void
    {
        $this->staff(attributes: ['is_active' => false]);

        $this->login()->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);

        $this->assertGuest();
    }

    // F01-05, SEC-06
    public function test_sixth_attempt_within_five_minutes_is_blocked(): void
    {
        $this->staff();

        foreach (range(1, StaffLoginRequest::MAX_ATTEMPTS) as $attempt) {
            $this->login(pin: '000000')->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);
        }

        // Percobaan ke-6 diblokir walau PIN-nya benar.
        $this->login()->assertSessionHasErrors(['phone' => 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.']);
        $this->assertGuest();

        $this->travel(StaffLoginRequest::DECAY_SECONDS + 1)->seconds();

        $this->login()->assertRedirect('/griya-demo/bendahara');
    }

    // SEC-06
    public function test_rate_limit_is_per_account_and_per_ip(): void
    {
        $this->staff();
        User::factory()->forTenant($this->tenant)->treasurer()->create(['phone' => '081200000099']);

        foreach (range(1, StaffLoginRequest::MAX_ATTEMPTS) as $attempt) {
            $this->login(pin: '000000');
        }

        // Akun lain dari IP yang sama tidak ikut terblokir.
        $this->login('081200000099')->assertRedirect('/griya-demo/bendahara');
        $this->post('/griya-demo/logout');

        // Akun yang sama dari IP lain juga tidak terblokir.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->login()->assertRedirect('/griya-demo/bendahara');
    }

    public function test_successful_login_resets_the_attempt_counter(): void
    {
        $this->staff();

        foreach (range(1, 4) as $attempt) {
            $this->login(pin: '000000');
        }

        $this->login()->assertRedirect('/griya-demo/bendahara');
        $this->post('/griya-demo/logout');

        foreach (range(1, 4) as $attempt) {
            $this->login(pin: '000000')->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);
        }
    }

    // F01-06
    public function test_logout_ends_the_session(): void
    {
        $this->staff();
        $this->login();

        $this->post('/griya-demo/logout')->assertRedirect('/griya-demo/login');

        $this->assertGuest();
        $this->get('/griya-demo/bendahara')->assertRedirect('/griya-demo/login');
    }

    // F01-07
    public function test_user_with_both_roles_can_open_both_areas(): void
    {
        $this->staff([Role::Admin, Role::Treasurer]);

        $this->login()->assertRedirect('/griya-demo/bendahara');

        $this->get('/griya-demo/bendahara')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Treasurer/Home'));
        $this->get('/griya-demo/admin')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Home'));
    }

    // ROLE-01
    public function test_guests_are_redirected_to_the_login_page_of_the_housing_estate(): void
    {
        $this->get('/griya-demo/bendahara')->assertRedirect('/griya-demo/login');
        $this->get('/griya-demo/admin')->assertRedirect('/griya-demo/login');
        $this->post('/griya-demo/logout')->assertRedirect('/griya-demo/login');
    }

    public function test_intended_page_is_opened_after_login(): void
    {
        $this->staff([Role::Admin, Role::Treasurer]);

        $this->get('/griya-demo/admin')->assertRedirect('/griya-demo/login');

        $this->post('/griya-demo/login', ['phone' => self::PHONE, 'pin' => UserFactory::DEFAULT_PIN])
            ->assertRedirect('/griya-demo/admin');
    }

    // ROLE-02
    public function test_treasurer_without_admin_role_cannot_open_admin_pages(): void
    {
        $this->actingAs($this->staff([Role::Treasurer]));

        $this->get('/griya-demo/admin')->assertForbidden();
        $this->get('/griya-demo/bendahara')->assertOk();
    }

    public function test_admin_without_treasurer_role_cannot_open_treasurer_pages(): void
    {
        $this->actingAs($this->staff([Role::Admin]));

        $this->get('/griya-demo/bendahara')->assertForbidden();
        $this->get('/griya-demo/admin')->assertOk();
    }

    public function test_logged_in_user_opening_login_is_sent_home(): void
    {
        $this->actingAs($this->staff([Role::Admin]));

        $this->get('/griya-demo/login')->assertRedirect('/griya-demo/admin');
    }

    public function test_login_only_works_in_the_users_own_housing_estate(): void
    {
        Tenant::factory()->create(['slug' => 'perumahan-lain']);
        $this->staff();

        $this->login(slug: 'perumahan-lain')->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);
        $this->assertGuest();
    }

    public function test_session_of_one_housing_estate_is_not_valid_in_another(): void
    {
        Tenant::factory()->create(['slug' => 'perumahan-lain']);
        $this->staff([Role::Admin, Role::Treasurer]);
        $this->login()->assertRedirect('/griya-demo/bendahara');

        // Di server sungguhan tiap request memuat ulang pengguna dari sesi; tiru itu di sini.
        $this->app['auth']->forgetGuards();
        $this->get('/perumahan-lain/bendahara')->assertRedirect('/perumahan-lain/login');

        $this->app['auth']->forgetGuards();
        $this->get('/perumahan-lain/admin')->assertRedirect('/perumahan-lain/login');

        // Sesi di perumahan asalnya tetap berlaku.
        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/bendahara')->assertOk();
    }

    // SEC-03
    public function test_pin_is_hashed_and_never_sent_to_the_browser(): void
    {
        $user = $this->staff([Role::Admin, Role::Treasurer]);

        $this->assertNotSame(UserFactory::DEFAULT_PIN, $user->pin_hash);
        $this->assertTrue(Hash::check(UserFactory::DEFAULT_PIN, $user->pin_hash));

        $this->login();
        $response = $this->get('/griya-demo/bendahara');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', ['name' => $user->name, 'roles' => ['admin', 'treasurer'], 'theme' => 'light'])
        );
        $this->assertStringNotContainsString($user->pin_hash, $response->getContent());
        $this->assertStringNotContainsString('pin_hash', $response->getContent());
        $this->assertStringNotContainsString('remember_token', $response->getContent());
    }

    public function test_login_sets_a_thirty_day_remember_cookie(): void
    {
        $this->travelTo('2026-10-06 19:30:00');
        $this->staff();

        $cookie = collect($this->login()->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

        $this->assertNotNull($cookie);
        $this->assertSame(
            now()->addMinutes(StaffLoginRequest::REMEMBER_MINUTES)->getTimestamp(),
            $cookie->getExpiresTime(),
        );
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_failed_login_does_not_keep_the_pin_in_the_session(): void
    {
        $this->staff();

        $this->login(pin: '000000')->assertSessionMissing('_old_input.pin');
    }
}
