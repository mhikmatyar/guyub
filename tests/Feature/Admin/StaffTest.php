<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\PatrolGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StaffAccess;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF = '/griya-demo/admin/pengguna';

    private const LOGIN = '/griya-demo/login';

    private const NEW_PIN = '246810';

    private Tenant $tenant;

    private TenantContext $context;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-10-06 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo']);
        $this->context = $this->app->make(TenantContext::class);
        $this->admin = User::factory()->forTenant($this->tenant)->create([
            'name' => 'Pak Admin',
            'phone' => '081200000001',
            'roles' => [Role::Admin->value],
        ]);

        $this->actingAs($this->admin);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function treasurer(array $attributes = []): User
    {
        return User::factory()->forTenant($this->tenant)->treasurer()->create([
            'name' => 'Bu Sari',
            'phone' => '081200000002',
            ...$attributes,
        ]);
    }

    private function add(array $data = [])
    {
        return $this->from(self::STAFF)->post(self::STAFF, [
            'name' => 'Bu Sari',
            'phone' => '081200000002',
            'roles' => ['treasurer'],
            'pin' => self::NEW_PIN,
            ...$data,
        ]);
    }

    private function edit(User $user, array $data)
    {
        return $this->from(self::STAFF)->put(self::STAFF."/{$user->id}", [
            'name' => $user->name,
            'phone' => $user->phone,
            'roles' => $user->roles,
            ...$data,
        ]);
    }

    private function resetPin(User $user, mixed $pin = self::NEW_PIN)
    {
        return $this->from(self::STAFF)->put(self::STAFF."/{$user->id}/pin", ['pin' => $pin]);
    }

    private function setActive(User $user, bool $active)
    {
        return $this->from(self::STAFF)->put(self::STAFF."/{$user->id}/status", ['is_active' => $active]);
    }

    private function staffCount(): int
    {
        return $this->inTenant(fn () => User::query()->count());
    }

    /** Tiru perangkat lain / request baru: guard dikosongkan lalu akun dimuat ulang dari sesi. */
    private function asGuest(): static
    {
        auth('web')->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function login(string $phone, string $pin)
    {
        return $this->from(self::LOGIN)->post(self::LOGIN, ['phone' => $phone, 'pin' => $pin]);
    }

    // F01-13
    public function test_admin_adds_a_treasurer_who_can_then_log_in(): void
    {
        $this->add(['name' => '  Bu Sari  ', 'phone' => '+62 812-0000-0002'])
            ->assertRedirect(self::STAFF)
            ->assertSessionHas('status');

        $user = $this->inTenant(fn () => User::query()->where('phone', '081200000002')->sole());

        $this->assertSame('Bu Sari', $user->name);
        $this->assertSame(['treasurer'], $user->roles);
        $this->assertTrue($user->is_active);
        $this->assertSame($this->tenant->id, $user->tenant_id);
        $this->assertNotSame(self::NEW_PIN, $user->pin_hash);
        $this->assertTrue(Hash::check(self::NEW_PIN, $user->pin_hash));

        $log = $this->inTenant(fn () => AuditLog::query()->sole());
        $this->assertSame('user.created', $log->action);
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertArrayNotHasKey('pin', $log->new_values);
        $this->assertArrayNotHasKey('pin_hash', $log->new_values);

        $this->asGuest()->login('081200000002', self::NEW_PIN)->assertRedirect('/griya-demo/bendahara');
        $this->assertAuthenticatedAs($user);
    }

    // F01-13
    public function test_one_person_can_hold_both_roles(): void
    {
        $this->add(['roles' => ['treasurer', 'admin']])->assertSessionHasNoErrors();

        $user = $this->inTenant(fn () => User::query()->where('phone', '081200000002')->sole());
        $this->assertSame(['admin', 'treasurer'], $user->roles);

        // Ganti akun lewat sesi baru, seperti login sungguhan.
        $this->asGuest()->actingAs($user);
        $this->get('/griya-demo/admin')->assertOk();
        $this->get('/griya-demo/bendahara')->assertOk();
    }

    public function test_list_shows_all_staff_of_this_housing_estate_without_pins(): void
    {
        $this->treasurer(['last_login_at' => '2026-10-05 20:00:00']);
        $this->treasurer(['name' => 'Pak Lama', 'phone' => '081200000003', 'is_active' => false]);
        User::factory()->forTenant(Tenant::factory()->create(['slug' => 'lain']))->create(['name' => 'Orang Lain']);

        $response = $this->get(self::STAFF)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Staff/Index')
            ->where('roles', ['admin', 'treasurer'])
            ->where('currentUserId', $this->admin->id)
            ->has('staff', 3)
            ->where('staff.0.name', 'Bu Sari')
            ->where('staff.0.roles', ['treasurer'])
            ->where('staff.0.last_login_on', '2026-10-05')
            ->where('staff.1.name', 'Pak Admin')
            ->where('staff.1.last_login_on', null)
            ->where('staff.2.name', 'Pak Lama')
            ->where('staff.2.is_active', false));

        $this->assertStringNotContainsString('pin_hash', $response->getContent());
        $this->assertStringNotContainsString('$2y$', $response->getContent());
        $this->assertStringNotContainsString('remember_token', $response->getContent());
    }

    // F01-14
    public function test_duplicate_phone_in_the_same_housing_estate_is_rejected(): void
    {
        $existing = $this->treasurer();

        $this->add(['name' => 'Orang Baru', 'phone' => '0812 0000 0002'])
            ->assertRedirect(self::STAFF)
            ->assertSessionHasErrors(['phone' => 'Nomor HP itu sudah dipakai akun lain di perumahan ini.']);
        $this->assertSame(2, $this->staffCount());

        // Mengubah akun lain ke nomor yang sudah dipakai juga ditolak; nomornya sendiri boleh.
        $this->edit($this->admin, ['phone' => '081200000002'])->assertSessionHasErrors('phone');
        $this->edit($existing, ['name' => 'Bu Sari Dewi'])->assertSessionHasNoErrors();
        $this->assertSame('081200000001', $this->admin->refresh()->phone);
    }

    // F01-14
    public function test_same_phone_is_allowed_in_another_housing_estate(): void
    {
        User::factory()->forTenant(Tenant::factory()->create(['slug' => 'lain']))->create(['phone' => '081200000002']);

        $this->add()->assertSessionHasNoErrors();

        $this->assertSame(2, $this->staffCount());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidStaff(): array
    {
        return [
            'tanpa nama' => [['name' => ''], 'name'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 101)], 'name'],
            'tanpa HP' => [['phone' => ''], 'phone'],
            'HP huruf' => [['phone' => 'nol delapan'], 'phone'],
            'HP terlalu pendek' => [['phone' => '0812'], 'phone'],
            'tanpa role' => [['roles' => []], 'roles'],
            'role bukan daftar' => [['roles' => 'admin'], 'roles'],
            'role tidak dikenal' => [['roles' => ['ketua']], 'roles.0'],
            'role super admin' => [['roles' => ['admin', 'super_admin']], 'roles.1'],
            'tanpa PIN' => [['pin' => ''], 'pin'],
            'PIN 3 digit' => [['pin' => '123'], 'pin'],
            'PIN huruf' => [['pin' => 'abcdef'], 'pin'],
        ];
    }

    #[DataProvider('invalidStaff')]
    public function test_invalid_account_is_rejected(array $data, string $field): void
    {
        $this->add($data)->assertRedirect(self::STAFF)->assertSessionHasErrors($field);

        $this->assertSame(1, $this->staffCount());
    }

    public function test_admin_edits_name_phone_and_roles_without_touching_the_pin(): void
    {
        $user = $this->treasurer();
        $pinHash = $user->pin_hash;

        $this->edit($user, ['name' => 'Bu Sari Dewi', 'phone' => '081299990000', 'roles' => ['admin', 'treasurer'], 'pin' => '999999'])
            ->assertRedirect(self::STAFF)
            ->assertSessionHas('status', 'Akun Bu Sari Dewi diperbarui.');

        $user->refresh();

        $this->assertSame('Bu Sari Dewi', $user->name);
        $this->assertSame('081299990000', $user->phone);
        $this->assertSame(['admin', 'treasurer'], $user->roles);
        $this->assertSame($pinHash, $user->pin_hash);

        $log = $this->inTenant(fn () => AuditLog::query()->sole());
        $this->assertSame('user.updated', $log->action);
        $this->assertSame(['treasurer'], $log->old_values['roles']);
        $this->assertSame(['admin', 'treasurer'], $log->new_values['roles']);
    }

    public function test_admin_cannot_remove_own_admin_role_or_deactivate_own_account(): void
    {
        $this->edit($this->admin, ['roles' => ['treasurer']])
            ->assertSessionHasErrors(['roles' => 'Anda tidak bisa mencabut role admin dari akun Anda sendiri.']);
        $this->setActive($this->admin, false)
            ->assertSessionHasErrors(['staff' => 'Anda tidak bisa menonaktifkan akun Anda sendiri.']);

        $this->admin->refresh();

        $this->assertSame(['admin'], $this->admin->roles);
        $this->assertTrue($this->admin->is_active);

        // Menambah role bendahara untuk diri sendiri boleh.
        $this->edit($this->admin, ['roles' => ['admin', 'treasurer']])->assertSessionHasNoErrors();
    }

    // F01-15
    public function test_reset_pin_makes_the_old_pin_useless(): void
    {
        $user = $this->treasurer();

        $this->resetPin($user)->assertRedirect(self::STAFF)->assertSessionHas('status');

        $this->assertTrue(Hash::check(self::NEW_PIN, $user->refresh()->pin_hash));

        $log = $this->inTenant(fn () => AuditLog::query()->sole());
        $this->assertSame('user.pin_reset', $log->action);
        $this->assertNull($log->new_values);

        $this->asGuest()->login('081200000002', UserFactory::DEFAULT_PIN)
            ->assertSessionHasErrors(['phone' => 'Nomor HP atau PIN salah.']);
        $this->assertGuest();

        $this->login('081200000002', self::NEW_PIN)->assertRedirect('/griya-demo/bendahara');
    }

    // F01-15
    public function test_reset_pin_ends_sessions_and_remember_cookies_of_that_account(): void
    {
        $user = $this->treasurer();
        $rememberToken = $user->remember_token;

        // Bendahara sedang masuk di HP-nya.
        $this->asGuest()->login('081200000002', UserFactory::DEFAULT_PIN)->assertRedirect('/griya-demo/bendahara');
        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/bendahara')->assertOk();

        // Admin mereset PIN-nya dari perangkat lain (tanpa menyentuh sesi bendahara).
        $this->inTenant(function () use ($user): void {
            $user->update(['pin_hash' => self::NEW_PIN]);
            StaffAccess::invalidateRememberCookies($user);
        });

        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/bendahara')
            ->assertRedirect(self::LOGIN)
            ->assertSessionHas('status', 'Sesi Anda sudah berakhir. Silakan masuk lagi.');
        $this->assertTrue(auth('web')->guest());
        $this->assertNotSame($rememberToken, $user->refresh()->remember_token);
    }

    public function test_reset_pin_through_the_page_rotates_the_remember_token(): void
    {
        $user = $this->treasurer();
        $rememberToken = $user->remember_token;

        $this->resetPin($user)->assertSessionHasNoErrors();

        $this->assertNotSame($rememberToken, $user->refresh()->remember_token);
    }

    public function test_admin_resetting_own_pin_stays_logged_in_on_this_device(): void
    {
        $this->asGuest()->login('081200000001', UserFactory::DEFAULT_PIN)->assertRedirect('/griya-demo/admin');

        $this->app['auth']->forgetGuards();
        $this->resetPin($this->admin)->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();
        $this->get(self::STAFF)->assertOk();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPins(): array
    {
        return ['kosong' => [''], '3 digit' => ['123'], '7 digit' => ['1234567'], 'huruf' => ['abcdef'], 'campuran' => ['12a456']];
    }

    #[DataProvider('invalidPins')]
    public function test_invalid_new_pin_is_rejected(mixed $pin): void
    {
        $user = $this->treasurer();
        $pinHash = $user->pin_hash;

        $this->resetPin($user, $pin)->assertRedirect(self::STAFF)->assertSessionHasErrors('pin');

        $this->assertSame($pinHash, $user->refresh()->pin_hash);
    }

    // F01-15
    public function test_deactivated_account_cannot_log_in_and_is_logged_out_everywhere(): void
    {
        $user = $this->treasurer();

        // Bendahara sedang masuk.
        $this->asGuest()->login('081200000002', UserFactory::DEFAULT_PIN)->assertRedirect('/griya-demo/bendahara');

        $this->inTenant(fn () => $user->update(['is_active' => false]));

        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/bendahara')->assertRedirect(self::LOGIN);
        $this->assertTrue(auth('web')->guest());

        $this->login('081200000002', UserFactory::DEFAULT_PIN)->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    // F01-15
    public function test_admin_deactivates_and_reactivates_an_account(): void
    {
        $user = $this->treasurer();
        $rememberToken = $user->remember_token;

        $this->setActive($user, false)
            ->assertRedirect(self::STAFF)
            ->assertSessionHas('status', 'Akun Bu Sari dinonaktifkan dan tidak bisa masuk lagi.');

        $this->assertFalse($user->refresh()->is_active);
        $this->assertNotSame($rememberToken, $user->remember_token);

        $this->setActive($user, true)->assertSessionHas('status', 'Akun Bu Sari diaktifkan lagi.');
        $this->assertTrue($user->refresh()->is_active);

        $this->assertSame(
            ['user.deactivated', 'user.activated'],
            $this->inTenant(fn () => AuditLog::query()->orderBy('id')->pluck('action')->all()),
        );

        $this->asGuest()->login('081200000002', UserFactory::DEFAULT_PIN)->assertRedirect('/griya-demo/bendahara');
    }

    public function test_ending_a_staff_session_keeps_the_patrol_login_on_the_same_phone(): void
    {
        $user = $this->treasurer();
        $group = $this->inTenant(fn () => PatrolGroup::factory()->numbered(2, 2)->create());

        $this->asGuest()->login('081200000002', UserFactory::DEFAULT_PIN)->assertRedirect('/griya-demo/bendahara');
        $this->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN])
            ->assertRedirect('/griya-demo/ronda');

        $this->inTenant(fn () => $user->update(['is_active' => false]));

        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/bendahara')->assertRedirect(self::LOGIN);

        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/ronda')->assertOk();
    }

    public function test_staff_of_another_housing_estate_cannot_be_changed(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain']);
        $outsider = User::factory()->forTenant($other)->create(['name' => 'Orang Lain', 'phone' => '081277770000']);
        $pinHash = $outsider->pin_hash;

        $this->edit($outsider, ['name' => 'Diubah'])->assertNotFound();
        $this->resetPin($outsider)->assertNotFound();
        $this->setActive($outsider, false)->assertNotFound();

        $outsider = $this->context->run($other, fn () => $outsider->fresh());

        $this->assertSame('Orang Lain', $outsider->name);
        $this->assertSame($pinHash, $outsider->pin_hash);
        $this->assertTrue($outsider->is_active);
    }

    public function test_only_admins_can_manage_staff(): void
    {
        $user = $this->treasurer();

        $attempts = fn () => [
            $this->get(self::STAFF),
            $this->add(['phone' => '081255550000']),
            $this->edit($this->admin, ['name' => 'Diubah']),
            $this->resetPin($this->admin),
            $this->setActive($this->admin, false),
        ];

        $this->asGuest()->actingAs($user);

        foreach ($attempts() as $response) {
            $response->assertForbidden();
        }

        $this->asGuest();

        foreach ($attempts() as $response) {
            $response->assertRedirect(self::LOGIN);
        }

        $this->assertSame(2, $this->staffCount());
        $this->assertSame('Pak Admin', $this->admin->refresh()->name);
        $this->assertTrue(Hash::check(UserFactory::DEFAULT_PIN, $this->admin->pin_hash));
    }
}
