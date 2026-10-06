<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = '/griya-demo/admin/pengaturan';

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake();

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo']);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);
        $this->actingAs($this->admin);
    }

    private function saveProfile(array $data = [])
    {
        return $this->from(self::SETTINGS)->post(self::SETTINGS.'/perumahan', ['name' => 'Griya Demo', ...$data]);
    }

    private function saveAmounts(mixed $amounts)
    {
        return $this->from(self::SETTINGS)->post(self::SETTINGS.'/nominal', ['amounts' => $amounts]);
    }

    public function test_admin_sees_current_settings(): void
    {
        $this->get(self::SETTINGS)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings')
                ->where('profile.name', 'Griya Demo')
                ->where('profile.max_logo_kb', 1024)
                ->where('quickAmounts.amounts', [500, 1000, 2000, 5000])
                ->where('quickAmounts.max_items', 6)
                ->where('tenant.logo_url', null)
            );
    }

    // F11-05
    public function test_admin_changes_the_name_and_it_shows_in_the_header(): void
    {
        $this->saveProfile(['name' => '  Griya Asri Sejahtera  '])
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHas('status', 'Data perumahan tersimpan.');

        $this->assertSame('Griya Asri Sejahtera', $this->tenant->fresh()->name);

        $this->get('/griya-demo/admin')->assertInertia(fn (Assert $page) => $page->where('tenant.name', 'Griya Asri Sejahtera'));
    }

    public function test_name_is_required_and_limited(): void
    {
        $this->saveProfile(['name' => ''])->assertSessionHasErrors(['name' => 'Nama perumahan wajib diisi.']);
        $this->saveProfile(['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');

        $this->assertSame('Griya Demo', $this->tenant->fresh()->name);
    }

    // F11-05
    public function test_admin_uploads_a_logo_and_everyone_can_load_it(): void
    {
        $this->saveProfile(['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertRedirect(self::SETTINGS);

        $path = $this->tenant->fresh()->logoPath();

        $this->assertNotNull($path);
        $this->assertStringStartsWith("tenants/{$this->tenant->id}/logo/", $path);
        $this->assertStringNotContainsString('logo.png', $path);
        Storage::assertExists($path);

        $this->get('/griya-demo/admin')->assertInertia(fn (Assert $page) => $page
            ->where('tenant.logo_url', fn (string $url) => str_contains($url, '/griya-demo/logo?v='))
        );

        // Halaman login (tanpa login) juga memuat logo.
        auth()->logout();
        $this->get('/griya-demo/logo')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_replacing_or_removing_the_logo_deletes_the_old_file(): void
    {
        $this->saveProfile(['logo' => UploadedFile::fake()->image('lama.png')]);
        $first = $this->tenant->fresh()->logoPath();

        $this->saveProfile(['logo' => UploadedFile::fake()->image('baru.jpg')]);
        $second = $this->tenant->fresh()->logoPath();

        $this->assertNotSame($first, $second);
        Storage::assertMissing($first);
        Storage::assertExists($second);

        // Menyimpan nama saja tidak menyentuh logo.
        $this->saveProfile(['name' => 'Griya Baru']);
        $this->assertSame($second, $this->tenant->fresh()->logoPath());

        $this->saveProfile(['remove_logo' => '1']);

        $this->assertNull($this->tenant->fresh()->logoPath());
        Storage::assertMissing($second);
        $this->get('/griya-demo/logo')->assertNotFound();
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function invalidLogos(): array
    {
        return [
            'pdf' => ['nota.pdf', 100, 'application/pdf'],
            'svg (bisa membawa skrip)' => ['logo.svg', 10, 'image/svg+xml'],
            'teks berekstensi png' => ['palsu.png', 10, 'text/plain'],
            'terlalu besar' => ['besar.png', 1025, 'image/png'],
        ];
    }

    // F11-06
    #[DataProvider('invalidLogos')]
    public function test_invalid_logo_is_rejected(string $name, int $kilobytes, string $mime): void
    {
        $this->saveProfile(['name' => 'Nama Baru', 'logo' => UploadedFile::fake()->create($name, $kilobytes, $mime)])
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHasErrors('logo');

        $this->assertNull($this->tenant->fresh()->logoPath());
        $this->assertSame('Griya Demo', $this->tenant->fresh()->name);
        $this->assertSame([], Storage::allFiles());
    }

    // F11-06
    public function test_logo_error_message_is_in_plain_indonesian(): void
    {
        $this->saveProfile(['logo' => UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors(['logo' => 'Logo harus berupa gambar JPG, PNG, atau WebP.']);

        $this->saveProfile(['logo' => UploadedFile::fake()->image('besar.png')->size(1025)])
            ->assertSessionHasErrors(['logo' => 'Ukuran logo paling besar 1 MB.']);
    }

    // F11-07
    public function test_admin_changes_the_quick_amounts(): void
    {
        $this->saveAmounts([5000, 500, '1000', 3000, 2000])
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHas('status', 'Tombol nominal tersimpan.');

        $this->assertSame([500, 1000, 2000, 3000, 5000], $this->tenant->fresh()->quickAmounts());

        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page
            ->where('quickAmounts.amounts', [500, 1000, 2000, 3000, 5000])
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'kosong' => [[]],
            'bukan daftar' => ['500'],
            'nol' => [[0, 500]],
            'negatif' => [[-500, 1000]],
            'desimal' => [[500.5, 1000]],
            'teks' => [['lima ratus', 1000]],
            'pemisah ribuan' => [['1.000', 2000]],
            'duplikat' => [[500, 500]],
            'di bawah minimum' => [[50]],
            'di atas maksimum' => [[1000001]],
            'terlalu banyak' => [[500, 1000, 2000, 3000, 4000, 5000, 10000]],
        ];
    }

    // F11-07
    #[DataProvider('invalidAmounts')]
    public function test_invalid_quick_amounts_are_rejected(mixed $amounts): void
    {
        $this->saveAmounts($amounts)->assertRedirect(self::SETTINGS)->assertSessionHasErrors();

        $this->assertSame(Tenant::DEFAULT_QUICK_AMOUNTS, $this->tenant->fresh()->quickAmounts());
    }

    public function test_saving_one_setting_keeps_the_others(): void
    {
        $this->saveAmounts([1000, 2000]);
        $this->saveProfile(['logo' => UploadedFile::fake()->image('logo.png')]);
        $this->saveAmounts([500]);

        $tenant = $this->tenant->fresh();

        $this->assertSame([500], $tenant->quickAmounts());
        $this->assertNotNull($tenant->logoPath());
    }

    public function test_only_admins_can_open_or_change_settings(): void
    {
        $treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $this->actingAs($treasurer);

        $this->get(self::SETTINGS)->assertForbidden();
        $this->saveProfile(['name' => 'Diubah Bendahara'])->assertForbidden();
        $this->saveAmounts([100])->assertForbidden();

        auth()->logout();

        $this->get(self::SETTINGS)->assertRedirect('/griya-demo/login');
        $this->saveProfile(['name' => 'Diubah Tamu'])->assertRedirect('/griya-demo/login');

        $this->assertSame('Griya Demo', $this->tenant->fresh()->name);
        $this->assertSame(Tenant::DEFAULT_QUICK_AMOUNTS, $this->tenant->fresh()->quickAmounts());
    }

    public function test_settings_of_another_housing_estate_are_untouched(): void
    {
        $other = Tenant::factory()->create(['name' => 'Perumahan Lain', 'slug' => 'perumahan-lain']);

        $this->saveProfile(['name' => 'Griya Baru', 'logo' => UploadedFile::fake()->image('logo.png')]);
        $this->saveAmounts([700]);

        $this->assertSame('Perumahan Lain', $other->fresh()->name);
        $this->assertNull($other->fresh()->logoPath());
        $this->assertSame(Tenant::DEFAULT_QUICK_AMOUNTS, $other->fresh()->quickAmounts());

        // Logo perumahan ini tidak tersaji di URL perumahan lain.
        $this->get('/perumahan-lain/logo')->assertNotFound();
        $this->get('/griya-demo/logo')->assertOk();
    }
}
