<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HousePinService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Cek rumah untuk warga dengan PIN rumah (PRD F-12).
 */
class HouseInfoTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/griya-demo/info/rumah';

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Asri', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
    }

    /** @return array{0: House, 1: House} */
    private function twoHouses(): array
    {
        return $this->inTenant(function (): array {
            $a = House::factory()->create(['block' => 'A', 'number' => '07']);
            $b = House::factory()->create(['block' => 'B', 'number' => '01']);
            Occupancy::factory()->for($a)->between('2026-10-01')->create(['resident_name' => 'Bu Rina']);
            Occupancy::factory()->for($b)->between('2026-10-01')->create(['resident_name' => 'Pak Telat']);

            return [$a->fresh(), $b->fresh()];
        });
    }

    private function cookieFor(House $house): array
    {
        return ['guyub_house_'.$this->tenant->getKey().'_'.$house->getKey() => hash('sha256', (string) $house->fresh()->info_pin_hash)];
    }

    public function test_halaman_cek_rumah_belum_menampilkan_saldo(): void
    {
        [$a] = $this->twoHouses();

        $this->get(self::PAGE)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/HouseInfo')
                ->where('summary', null)
                ->where('selected', null)
                ->has('houses', 2)
            );
    }

    public function test_pin_benar_menampilkan_hanya_rumah_itu(): void
    {
        [$a, $b] = $this->twoHouses();
        $pin = $this->inTenant(fn () => app(HousePinService::class)->issue($a));

        $this->post('/griya-demo/info/rumah', ['rumah' => $a->id, 'pin' => $pin])
            ->assertRedirectContains(self::PAGE.'?rumah='.$a->id);

        $this->withCookies($this->cookieFor($a))
            ->get(self::PAGE.'?rumah='.$a->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/HouseInfo')
                ->where('summary.code', 'A-07')
                ->where('summary.kosong', false)
                ->missing('summary.resident')
            );

        // Rumah lain tidak ikut terbuka.
        $this->withCookies($this->cookieFor($a))
            ->get(self::PAGE.'?rumah='.$b->id)
            ->assertInertia(fn (Assert $page) => $page->where('summary', null));
    }

    public function test_rincian_harian_satu_bulan_hanya_untuk_rumah_itu(): void
    {
        [$a] = $this->twoHouses();
        $pin = $this->inTenant(fn () => app(HousePinService::class)->issue($a));
        $this->post('/griya-demo/info/rumah', ['rumah' => $a->id, 'pin' => $pin]);

        $this->withCookies($this->cookieFor($a))
            ->get(self::PAGE.'?rumah='.$a->id.'&bulan=2026-11')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/HouseInfo')
                ->where('summary.bulan', '2026-11')
                ->has('summary.days', 30)
                ->where('summary.days.0.date', '2026-11-01')
                ->missing('summary.resident')
            );
    }

    public function test_pin_salah_ditolak(): void
    {
        [$a] = $this->twoHouses();
        $this->inTenant(fn () => app(HousePinService::class)->issue($a));

        $this->post('/griya-demo/info/rumah', ['rumah' => $a->id, 'pin' => '000000'])
            ->assertSessionHasErrors('pin');

        $this->get(self::PAGE.'?rumah='.$a->id)
            ->assertInertia(fn (Assert $page) => $page->where('summary', null));
    }

    public function test_rumah_tanpa_pin_belum_bisa_dicek(): void
    {
        [$a] = $this->twoHouses();

        $this->post('/griya-demo/info/rumah', ['rumah' => $a->id, 'pin' => '123456'])
            ->assertSessionHasErrors(['pin' => 'PIN untuk rumah ini belum dibuat. Hubungi bendahara.']);
    }

    public function test_percobaan_salah_dibatasi(): void
    {
        [$a] = $this->twoHouses();
        $this->inTenant(fn () => app(HousePinService::class)->issue($a));

        for ($i = 0; $i < 5; $i++) {
            $this->post('/griya-demo/info/rumah', ['rumah' => $a->id, 'pin' => '000000']);
        }

        $this->post('/griya-demo/info/rumah', ['rumah' => $a->id, 'pin' => '000000'])
            ->assertSessionHasErrors('pin');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('pin'));
    }

    public function test_ganti_pin_membatalkan_cookie_lama(): void
    {
        [$a] = $this->twoHouses();
        $this->inTenant(fn () => app(HousePinService::class)->issue($a));
        $lama = $this->cookieFor($a);

        $this->inTenant(fn () => app(HousePinService::class)->issue($a));

        $this->withCookies($lama)
            ->get(self::PAGE.'?rumah='.$a->id)
            ->assertInertia(fn (Assert $page) => $page->where('summary', null));
    }

    public function test_penghuni_baru_menghapus_pin_lama(): void
    {
        [$a] = $this->twoHouses();
        $this->inTenant(fn () => app(HousePinService::class)->issue($a));

        $this->inTenant(function () use ($a): void {
            $a->refresh();
            $this->assertNotNull($a->info_pin_hash);

            app(HousePinService::class)->clear($a);
            $this->assertNull($a->fresh()->info_pin_hash);
        });
    }

    public function test_pengurus_membuat_pin_dan_hanya_hash_disimpan(): void
    {
        [$a] = $this->twoHouses();
        $admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);

        $response = $this->actingAs($admin)->post('/griya-demo/admin/rumah/'.$a->id.'/pin');
        $response->assertRedirect();

        $pin = session('house_pin')['pin'];
        $this->assertMatchesRegularExpression('/^\d{6}$/', $pin);

        $this->inTenant(function () use ($a, $pin): void {
            $fresh = $a->fresh();
            $this->assertNotSame($pin, $fresh->info_pin_hash);
            $this->assertTrue(app(HousePinService::class)->matches($fresh, $pin));
        });
    }

    public function test_halaman_rincian_rumah_tampil_setelah_pin_dibuat(): void
    {
        [$a] = $this->twoHouses();
        $admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);

        $this->actingAs($admin)->post('/griya-demo/admin/rumah/'.$a->id.'/pin');

        $this->actingAs($admin)
            ->get('/griya-demo/admin/rumah/'.$a->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses/Show')
                ->where('house.hasPin', true)
                ->whereType('house.pinSetAt', 'string')
            );
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }
}
