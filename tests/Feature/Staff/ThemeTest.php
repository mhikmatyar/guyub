<?php

namespace Tests\Feature\Staff;

use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '081200000002';

    private const THEME = '/griya-demo/tema';

    private Tenant $tenant;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));
        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari', 'phone' => self::PHONE]);
    }

    private function login()
    {
        return $this->from('/griya-demo/login')->post('/griya-demo/login', ['phone' => self::PHONE, 'pin' => UserFactory::DEFAULT_PIN]);
    }

    private function logout(): void
    {
        $this->post('/griya-demo/logout');
        $this->app['auth']->forgetGuards();
    }

    // F21-01
    public function test_new_account_starts_with_the_light_theme(): void
    {
        $this->assertSame('light', $this->treasurer->refresh()->preferred_theme);

        $this->login()->assertRedirect('/griya-demo/bendahara');
        $this->get('/griya-demo/bendahara')->assertInertia(fn (Assert $page) => $page->where('auth.user.theme', 'light'));
    }

    // F21-02
    public function test_chosen_theme_is_saved_on_the_account_and_survives_logging_out_and_in(): void
    {
        $this->login();
        $this->postJson(self::THEME, ['theme' => 'dark'])->assertNoContent();
        $this->assertSame('dark', $this->treasurer->refresh()->preferred_theme);

        $this->logout();
        $this->get('/griya-demo/login')->assertInertia(fn (Assert $page) => $page->where('auth.user', null));

        // Login lagi (di HP mana pun): tetap gelap, dan halaman pertama langsung digambar gelap.
        $this->login()->assertRedirect('/griya-demo/bendahara');
        $home = $this->get('/griya-demo/bendahara');
        $home->assertInertia(fn (Assert $page) => $page->where('auth.user.theme', 'dark'));
        $this->assertStringContainsString('var account = "dark";', $home->getContent());

        $this->postJson(self::THEME, ['theme' => 'light'])->assertNoContent();
        $this->assertSame('light', $this->treasurer->refresh()->preferred_theme);
        $this->assertStringContainsString('var account = "light";', $this->get('/griya-demo/bendahara')->getContent());
    }

    public function test_only_light_or_dark_is_accepted(): void
    {
        $this->actingAs($this->treasurer);

        foreach ([['theme' => 'ungu'], ['theme' => ''], [], ['theme' => ['dark']]] as $payload) {
            $this->postJson(self::THEME, $payload)->assertUnprocessable()->assertJsonValidationErrors('theme');
        }

        $this->assertSame('light', $this->treasurer->refresh()->preferred_theme);
    }

    public function test_theme_belongs_to_one_account_only(): void
    {
        $admin = User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi', 'phone' => '081200000001']);

        $this->actingAs($this->treasurer)->postJson(self::THEME, ['theme' => 'dark'])->assertNoContent();

        $this->assertSame('dark', $this->treasurer->refresh()->preferred_theme);
        $this->assertSame('light', $admin->refresh()->preferred_theme);
    }

    // F21-03 (sisi server): akun kelompok dan tamu tidak punya tema di akun; pilihannya per HP.
    public function test_guests_and_patrol_groups_cannot_save_a_theme_on_the_server(): void
    {
        $this->postJson(self::THEME, ['theme' => 'dark'])->assertUnauthorized();
        $this->assertStringContainsString('var account = null;', $this->get('/griya-demo/login')->getContent());

        $group = $this->app->make(TenantContext::class)->run($this->tenant, fn () => PatrolGroup::factory()
            ->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 1)->create());
        $this->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();

        $this->postJson(self::THEME, ['theme' => 'dark'])->assertUnauthorized();
        $this->assertStringContainsString('var account = null;', $this->get('/griya-demo/ronda')->getContent());
        $this->assertSame('light', $this->treasurer->refresh()->preferred_theme);
    }
}
