<?php

namespace Tests\Feature;

use App\Console\Commands\SetupTenant;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Command `guyub:setup-tenant`: perumahan baru + admin pertama (OPS-03).
 */
class SetupTenantCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function input(array $overrides = []): array
    {
        return [
            '--name' => 'Griya Asri',
            '--slug' => 'griya-asri',
            '--admin-name' => 'Pak Budi',
            '--admin-phone' => '+62 812-3456-7890',
            '--pin' => '246810',
            ...$overrides,
        ];
    }

    private function inTenant(Tenant $tenant, callable $callback): mixed
    {
        return $this->app->make(TenantContext::class)->run($tenant, $callback);
    }

    // OPS-03
    public function test_it_creates_a_tenant_with_its_first_admin_and_defaults(): void
    {
        $this->artisan('guyub:setup-tenant', $this->input())
            ->expectsOutputToContain('Perumahan [Griya Asri] dibuat.')
            ->expectsOutputToContain('/griya-asri/login')
            ->assertSuccessful();

        $tenant = Tenant::query()->where('slug', 'griya-asri')->sole();

        $this->assertSame('Griya Asri', $tenant->name);
        $this->assertSame('Asia/Jakarta', $tenant->timezone);
        $this->assertNull($tenant->go_live_date);

        $this->inTenant($tenant, function () use ($tenant): void {
            $admin = User::query()->sole();

            $this->assertSame('Pak Budi', $admin->name);
            // Nomor disimpan dalam bentuk lokal, PIN ter-hash.
            $this->assertSame('081234567890', $admin->phone);
            $this->assertSame([Role::Admin->value], $admin->roles);
            $this->assertTrue($admin->is_active);
            $this->assertNotSame('246810', $admin->pin_hash);
            $this->assertTrue(Hash::check('246810', $admin->pin_hash));

            $this->assertSame(1, DuesType::query()->where('code', DuesType::JIMPITAN)->count());
            $this->assertSame(ExpenseCategory::DEFAULTS, ExpenseCategory::query()->orderBy('sort')->pluck('name')->all());

            $log = AuditLog::query()->sole();

            $this->assertSame('tenant.created', $log->action);
            $this->assertTrue($log->subject->is($tenant));
            $this->assertNull($log->actor_id);
            $this->assertStringNotContainsString('246810', json_encode($log->new_values));
        });
    }

    // OPS-03
    public function test_the_new_admin_can_log_in_and_reach_the_admin_pages(): void
    {
        $this->withoutVite();
        $this->artisan('guyub:setup-tenant', $this->input())->assertSuccessful();

        $this->post('/griya-asri/login', ['phone' => '081234567890', 'pin' => '246810'])->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/griya-asri/admin')->assertOk();
    }

    // OPS-03
    public function test_a_duplicate_slug_is_rejected_without_creating_anything(): void
    {
        $this->artisan('guyub:setup-tenant', $this->input())->assertSuccessful();

        $this->artisan('guyub:setup-tenant', $this->input(['--name' => 'Griya Asri Dua', '--admin-phone' => '081200000009']))
            ->expectsOutputToContain('Alamat perumahan [griya-asri] sudah dipakai perumahan lain.')
            ->expectsOutputToContain('Tidak ada yang dibuat.')
            ->assertFailed();

        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame(1, User::query()->withoutGlobalScopes()->count());
    }

    /**
     * @param  array<string, string>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_without_creating_anything(array $overrides, string $message): void
    {
        $this->artisan('guyub:setup-tenant', $this->input($overrides))
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertSame(0, Tenant::query()->count());
        $this->assertSame(0, User::query()->withoutGlobalScopes()->count());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidInput(): array
    {
        return [
            'nama kosong' => [['--name' => ' '], 'Nama perumahan wajib diisi.'],
            'slug berhuruf besar dan spasi' => [['--slug' => 'Griya Asri'], 'hanya boleh huruf kecil'],
            'slug dipakai aplikasi' => [['--slug' => SetupTenant::RESERVED_SLUGS[0]], 'dipakai aplikasi'],
            'nomor HP bukan angka' => [['--admin-phone' => 'budi'], 'Nomor HP admin tidak benar.'],
            'PIN lima angka' => [['--pin' => '12345'], 'PIN harus 6 angka.'],
            'PIN berhuruf' => [['--pin' => '12345a'], 'PIN harus 6 angka.'],
            'zona waktu tak dikenal' => [['--timezone' => 'Mars/Olympus'], 'Zona waktu tidak dikenal.'],
        ];
    }

    public function test_missing_values_are_asked_and_the_slug_defaults_to_the_name(): void
    {
        $this->artisan('guyub:setup-tenant')
            ->expectsQuestion('Nama perumahan', 'Puri Indah Blok C')
            ->expectsQuestion('Alamat di URL (slug)', 'puri-indah-blok-c')
            ->expectsQuestion('Nama admin pertama', 'Bu Sari')
            ->expectsQuestion('Nomor HP admin', '0813 1111 2222')
            ->expectsQuestion('PIN admin (6 angka, tidak ditampilkan)', '135790')
            ->assertSuccessful();

        $tenant = Tenant::query()->where('slug', 'puri-indah-blok-c')->sole();

        $this->assertSame('081311112222', $this->inTenant($tenant, fn () => User::query()->sole()->phone));
    }

    // Dua perumahan boleh punya admin dengan nomor HP yang sama (nomor unik per perumahan).
    public function test_the_same_phone_number_can_administer_two_tenants(): void
    {
        $this->artisan('guyub:setup-tenant', $this->input())->assertSuccessful();
        $this->artisan('guyub:setup-tenant', $this->input(['--name' => 'Puri Indah', '--slug' => 'puri-indah']))->assertSuccessful();

        $this->assertSame(2, Tenant::query()->count());
        $this->assertSame(2, User::query()->withoutGlobalScopes()->where('phone', '081234567890')->count());
    }
}
