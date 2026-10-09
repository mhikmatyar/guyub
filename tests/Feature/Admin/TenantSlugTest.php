<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantSlug;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin mengganti alamat perumahan di URL (slug) dari Pengaturan (F-11, T-64).
 */
class TenantSlugTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo']);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value], 'phone' => '081200000001']);
        $this->actingAs($this->admin);
    }

    private function changeTo(mixed $slug, string $from = 'griya-demo')
    {
        return $this->from("/{$from}/admin/pengaturan")->post("/{$from}/admin/pengaturan/alamat", ['slug' => $slug]);
    }

    /**
     * @return list<string>
     */
    private function oldSlugs(): array
    {
        return DB::table(TenantSlug::TABLE)->where('tenant_id', $this->tenant->id)->orderBy('slug')->pluck('slug')->all();
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->app->make(TenantContext::class)->run($this->tenant->refresh(), $callback);
    }

    // F11-08
    public function test_admin_changes_the_address_and_lands_on_the_new_one(): void
    {
        $this->get('/griya-demo/admin/pengaturan')->assertInertia(fn (Assert $page) => $page
            ->where('profile.slug', 'griya-demo')
            ->where('profile.max_slug_length', 50));

        $this->changeTo(' griya-asri ')
            ->assertRedirect('/griya-asri/admin/pengaturan')
            ->assertSessionHas('status', 'Alamat perumahan diganti. Alamat lama otomatis dialihkan ke alamat baru.');

        $this->assertSame('griya-asri', $this->tenant->refresh()->slug);
        $this->assertSame(['griya-demo'], $this->oldSlugs());

        // Admin tetap login di alamat baru, dan halaman memakai alamat baru.
        $this->get('/griya-asri/admin/pengaturan')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('profile.slug', 'griya-asri')
            ->where('tenant.slug', 'griya-asri'));

        $this->inTenant(function (): void {
            $log = AuditLog::query()->where('action', 'tenant.slug_changed')->sole();

            $this->assertSame(['slug' => 'griya-demo'], $log->old_values);
            $this->assertSame(['slug' => 'griya-asri'], $log->new_values);
            $this->assertSame($this->admin->id, $log->actor_id);
        });
    }

    // F11-09
    public function test_the_old_address_redirects_to_the_new_one_keeping_path_and_query(): void
    {
        $this->changeTo('griya-asri');

        $this->get('/griya-demo/admin/pengaturan')->assertRedirect('/griya-asri/admin/pengaturan');
        $this->get('/griya-demo/laporan/penghuni/2026-11?blok=C')->assertRedirect('/griya-asri/laporan/penghuni/2026-11?blok=C');

        // Tamu (tautan lama di pesan WA): halaman login dan info warga ikut dialihkan.
        auth()->logout();
        $this->get('/griya-demo/login')->assertRedirect('/griya-asri/login');
        $this->get('/griya-demo/info')->assertRedirect('/griya-asri/info');
        $this->get('/griya-asri/login')->assertOk();

        // Alamat yang tidak pernah dipakai tetap tidak ditemukan.
        $this->get('/griya-lain/login')->assertNotFound();
    }

    // F11-10
    public function test_data_sent_to_the_old_address_is_still_accepted(): void
    {
        $this->changeTo('griya-asri');
        auth()->logout();

        // Kiriman (POST) tidak bisa dialihkan tanpa kehilangan isinya: diterima sebagai milik perumahan itu.
        $this->post('/griya-demo/login', ['phone' => '081200000001', 'pin' => UserFactory::DEFAULT_PIN])
            ->assertRedirect('/griya-asri/admin');

        $this->assertAuthenticatedAs($this->admin);
    }

    // F11-11
    public function test_going_back_to_a_previous_address_is_allowed(): void
    {
        $this->changeTo('griya-asri');
        $this->changeTo('griya-demo', from: 'griya-asri')->assertRedirect('/griya-demo/admin/pengaturan');

        $this->assertSame('griya-demo', $this->tenant->refresh()->slug);
        // Alamat yang dipakai lagi berhenti menjadi pengalihan; alamat yang ditinggalkan menggantikannya.
        $this->assertSame(['griya-asri'], $this->oldSlugs());
        $this->get('/griya-demo/admin/pengaturan')->assertOk();
        $this->get('/griya-asri/admin/pengaturan')->assertRedirect('/griya-demo/admin/pengaturan');
    }

    public function test_saving_the_same_address_changes_nothing(): void
    {
        $this->changeTo('griya-demo')
            ->assertRedirect('/griya-demo/admin/pengaturan')
            ->assertSessionHas('status', 'Alamat perumahan tidak berubah.');

        $this->assertSame([], $this->oldSlugs());
        $this->assertSame(0, $this->inTenant(fn () => AuditLog::query()->count()));
    }

    // F11-12
    #[DataProvider('invalidSlugs')]
    public function test_invalid_addresses_are_rejected(mixed $slug, string $message): void
    {
        $other = Tenant::factory()->create(['slug' => 'puri-indah']);
        DB::table(TenantSlug::TABLE)->insert(['tenant_id' => $other->id, 'slug' => 'puri-lama', 'created_at' => now(), 'updated_at' => now()]);

        $this->changeTo($slug)
            ->assertRedirect('/griya-demo/admin/pengaturan')
            ->assertSessionHasErrors(['slug' => $message]);

        $this->assertSame('griya-demo', $this->tenant->refresh()->slug);
        $this->assertSame([], $this->oldSlugs());
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function invalidSlugs(): array
    {
        return [
            'kosong' => ['', 'Alamat perumahan wajib diisi.'],
            'huruf besar' => ['Griya-Asri', 'Alamat perumahan hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.'],
            'spasi' => ['griya asri', 'Alamat perumahan hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.'],
            'garis miring' => ['griya/asri', 'Alamat perumahan hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.'],
            'tanda hubung di ujung' => ['griya-', 'Alamat perumahan hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.'],
            'terlalu panjang' => [str_repeat('a', 51), 'Alamat perumahan paling panjang 50 huruf.'],
            'dipakai aplikasi' => ['admin', 'Alamat itu dipakai aplikasi. Pilih yang lain.'],
            'dipakai perumahan lain' => ['puri-indah', 'Alamat itu sudah dipakai perumahan lain.'],
            'alamat lama perumahan lain' => ['puri-lama', 'Alamat itu sudah dipakai perumahan lain.'],
            'bukan teks' => [['griya-asri'], 'Alamat perumahan hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.'],
        ];
    }

    // F11-13
    public function test_the_address_cannot_change_while_a_patrol_session_is_still_open(): void
    {
        $session = $this->inTenant(fn () => PatrolSession::factory()->create(['date' => now()->toDateString()]));

        $this->changeTo('griya-asri')->assertSessionHasErrors([
            'slug' => 'Masih ada sesi ronda yang belum diserahkan. Ganti alamat setelah petugas menyerahkan laporannya.',
        ]);
        $this->assertSame('griya-demo', $this->tenant->refresh()->slug);

        $this->inTenant(fn () => $session->update(['status' => 'submitted']));

        $this->changeTo('griya-asri')->assertSessionHasNoErrors();
        $this->assertSame('griya-asri', $this->tenant->refresh()->slug);
    }

    // F11-14
    public function test_only_admins_can_change_the_address(): void
    {
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
        $this->changeTo('griya-asri')->assertForbidden();

        auth()->logout();
        $this->changeTo('griya-asri')->assertRedirect('/griya-demo/login');

        $this->assertSame('griya-demo', $this->tenant->refresh()->slug);
    }

    // F11-12
    public function test_an_old_address_cannot_be_claimed_by_a_new_estate(): void
    {
        $this->changeTo('griya-asri');

        $this->artisan('guyub:setup-tenant', ['--name' => 'Perumahan Baru', '--slug' => 'griya-demo', '--admin-name' => 'Pak Baru', '--admin-phone' => '081200000009', '--pin' => '246810'])
            ->expectsOutputToContain('Tidak ada yang dibuat.')
            ->assertFailed();

        $this->assertSame(1, Tenant::query()->count());
    }
}
