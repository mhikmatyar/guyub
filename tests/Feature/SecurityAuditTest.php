<?php

namespace Tests\Feature;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotSetException;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Audit keamanan (T-55): izin tiap endpoint, isolasi antar perumahan, berkas unggahan,
 * header, CSRF, dan scope tenant.
 */
class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    /** Rute di bawah /{tenant} yang memang terbuka tanpa login. */
    private const PUBLIC_ROUTES = [
        'login', 'login.store', 'patrol.login', 'tenant.logo', 'tenant.manifest',
        'public.info', 'public.info.unlock', 'public.info.month', 'public.info.pdf',
    ];

    /** Rute pengurus yang boleh dipakai semua role pengurus (tidak perlu `role:`). */
    private const ANY_STAFF_ROUTES = ['logout', 'theme.update'];

    private TenantContext $context;

    /** @var array<string, mixed> */
    private array $a;

    /** @var array<string, mixed> */
    private array $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-07 21:00:00', 'Asia/Jakarta'));
        $this->context = $this->app->make(TenantContext::class);

        $this->a = $this->estate('Griya Demo', 'griya-demo', '0812');
        $this->b = $this->estate('Taman Sari', 'taman-sari', '0813');
    }

    /**
     * Satu perumahan lengkap: pengurus, kelompok, rumah, sesi, kas, pinjaman.
     *
     * @return array<string, mixed>
     */
    private function estate(string $name, string $slug, string $prefix): array
    {
        $tenant = Tenant::factory()->create(['name' => $name, 'slug' => $slug, 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $data = [
            'tenant' => $tenant,
            'treasurer' => User::factory()->forTenant($tenant)->treasurer()->create(['name' => "Bendahara {$name}", 'phone' => "{$prefix}00000002"]),
            'admin' => User::factory()->forTenant($tenant)->create(['name' => "Admin {$name}", 'phone' => "{$prefix}00000001"]),
        ];

        return $this->context->run($tenant, function () use ($data, $name): array {
            $jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            // 7 Oktober 2026 hari Rabu.
            $group = PatrolGroup::factory()->for($period, 'period')->numbered(1, 3)->create();
            $member = PatrolMember::factory()->for($group, 'group')->create(['name' => "Petugas {$name}"]);
            $category = ExpenseCategory::factory()->create(['name' => "Kategori {$name}"]);
            $house = House::factory()->create(['block' => 'A', 'number' => '01']);
            $occupancy = Occupancy::factory()->for($house)->between('2026-10-01')->create(['resident_name' => "Warga Rahasia {$name}"]);
            $confirmed = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $group->id, 'status' => PatrolSessionStatus::Confirmed, 'recorded_total' => 2000, 'received_amount' => 2000, 'difference' => 0]);
            $contribution = Contribution::factory()->forOccupancy($occupancy)->for($jimpitan, 'duesType')->create(['date' => '2026-10-05', 'amount' => 2000, 'patrol_session_id' => $confirmed->id]);
            $submitted = PatrolSession::factory()->create(['date' => '2026-10-06', 'patrol_group_id' => $group->id, 'status' => PatrolSessionStatus::Submitted, 'recorded_total' => 0]);
            $open = PatrolSession::factory()->create(['date' => '2026-10-07', 'patrol_group_id' => $group->id, 'status' => PatrolSessionStatus::Open]);
            $open->attendees()->attach($member);
            CashTransaction::factory()->create(['date' => '2026-10-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1000000, 'description' => 'Saldo awal kas']);
            $expense = CashTransaction::factory()->create(['date' => '2026-10-03', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 20000, 'description' => "Belanja rahasia {$name}", 'expense_category_id' => $category->id]);
            $loan = Loan::factory()->create(['principal' => 500000, 'borrowed_on' => '2026-10-01']);

            return [...$data, ...compact('period', 'group', 'member', 'category', 'house', 'occupancy', 'confirmed', 'contribution', 'submitted', 'open', 'expense', 'loan')];
        });
    }

    private function asGuest(): static
    {
        // Tanpa auth()->logout(): di luar permintaan tidak ada perumahan aktif untuk memuat pengguna.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function asPatrol(): static
    {
        $this->asGuest()->post('/griya-demo/login/kelompok', ['group_id' => $this->a['group']->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /**
     * Sidik jari data satu perumahan: berubah bila ada baris yang ditambah, dihapus, atau diubah.
     */
    private function fingerprint(Tenant $tenant): string
    {
        $tables = ['cash_transactions', 'contributions', 'loans', 'patrol_sessions', 'houses', 'occupancies', 'patrol_groups', 'patrol_members', 'expense_categories', 'users', 'audit_logs', 'book_closings', 'dues_rates'];

        return collect($tables)->map(fn (string $table) => $table.':'.md5(json_encode(
            DB::table($table)->where('tenant_id', $tenant->id)->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except(['updated_at', 'last_login_at', 'remember_token'])->all())
        )))->implode('|').'|tenant:'.md5((string) DB::table('tenants')->where('id', $tenant->id)->value('settings'));
    }

    /**
     * @return list<RoutingRoute>
     */
    private function tenantRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RoutingRoute $route) => str_starts_with($route->uri(), '{tenant}')));
    }

    // ROLE-11
    public function test_every_non_public_route_requires_login_and_a_role(): void
    {
        $routes = $this->tenantRoutes();
        $this->assertGreaterThan(90, count($routes));

        foreach ($routes as $route) {
            $name = (string) $route->getName();
            $middleware = $route->gatherMiddleware();
            $label = implode('|', $route->methods()).' '.$route->uri();

            $this->assertNotSame('', $name, "{$label} belum bernama");
            $this->assertContains('tenant', $middleware, "{$label} tanpa middleware tenant");

            if (in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            if (in_array('patrol', $middleware, true)) {
                $this->assertStringStartsWith('{tenant}/ronda', $route->uri(), $label);

                continue;
            }

            $this->assertContains('auth', $middleware, "{$label} bisa dibuka tanpa login");
            $this->assertContains('staff', $middleware, "{$label} tidak memeriksa akun pengurus aktif");

            if (! in_array($name, self::ANY_STAFF_ROUTES, true)) {
                $this->assertNotEmpty(array_filter($middleware, fn (string $item) => str_starts_with($item, 'role:')), "{$label} tidak memeriksa role");
            }
        }

        // Di luar /{tenant} hanya ada halaman muka, cek kesehatan, dan halaman contoh komponen (non-produksi).
        $others = collect(Route::getRoutes()->getRoutes())->reject(fn (RoutingRoute $route) => str_starts_with($route->uri(), '{tenant}'))->map->uri()->sort()->values()->all();
        $this->assertSame(['/', '_ui', 'up'], $others);
    }

    // ROLE-11 (dibuktikan dengan permintaan sungguhan, bukan hanya daftar middleware)
    public function test_guests_are_sent_to_login_on_every_private_page_and_action(): void
    {
        $before = $this->fingerprint($this->a['tenant']);

        foreach ($this->tenantRoutes() as $route) {
            if (in_array($route->getName(), self::PUBLIC_ROUTES, true) || $route->getName() === 'patrol.logout') {
                continue;
            }

            $url = '/'.preg_replace(['/\{tenant\}/', '/\{month\}/', '/\{year\}/', '/\{\w+\}/'], ['griya-demo', '2026-10', '2026', '1'], $route->uri());
            $method = strtolower(collect($route->methods())->reject(fn (string $verb) => $verb === 'HEAD')->first());

            $response = $this->asGuest()->{$method}($url);
            $this->assertSame(302, $response->status(), "{$method} {$url} menjawab {$response->status()}");
            $response->assertRedirect('/griya-demo/login');
        }

        $this->assertSame($before, $this->fingerprint($this->a['tenant']));
    }

    // ROLE-04
    public function test_admin_without_the_treasurer_role_cannot_do_treasurer_work(): void
    {
        $before = $this->fingerprint($this->a['tenant']);
        $this->actingAs($this->a['admin']);
        $uuid = (string) Str::uuid();

        foreach ([
            ['post', "/griya-demo/bendahara/setoran/{$this->a['submitted']->id}/konfirmasi", ['received_amount' => 0]],
            ['post', '/griya-demo/bendahara/setoran/langsung', ['house_id' => $this->a['house']->id, 'amount' => 5000, 'date' => '2026-10-07', 'client_uuid' => $uuid]],
            ['post', '/griya-demo/bendahara/kas/pengeluaran', ['expense_category_id' => $this->a['category']->id, 'amount' => 5000, 'date' => '2026-10-07', 'description' => 'Uji', 'client_uuid' => $uuid]],
            ['post', '/griya-demo/bendahara/kas/tutup-buku', ['month' => '2026-09']],
            ['post', '/griya-demo/bendahara/kas/pinjaman', ['lender_name' => 'Kas RT', 'purpose' => 'Uji', 'principal' => 1000, 'borrowed_on' => '2026-10-07', 'disbursed_to_cash' => true, 'client_uuid' => $uuid]],
            ['post', "/griya-demo/bendahara/kas/pinjaman/{$this->a['loan']->id}/cicilan", ['amount' => 1000, 'date' => '2026-10-07', 'client_uuid' => $uuid]],
            ['post', "/griya-demo/bendahara/koreksi/setoran/{$this->a['contribution']->id}", ['amount' => 1000, 'reason' => 'Uji']],
            ['post', "/griya-demo/bendahara/koreksi/pengeluaran/{$this->a['expense']->id}", ['amount' => 1000, 'reason' => 'Uji']],
            ['post', "/griya-demo/bendahara/koreksi/sesi/{$this->a['confirmed']->id}", ['amount' => 1000, 'reason' => 'Uji']],
            ['get', '/griya-demo/bendahara', []],
            ['get', '/griya-demo/bendahara/setoran', []],
            ['get', '/griya-demo/bendahara/kas', []],
            ['get', '/griya-demo/bendahara/warga', []],
        ] as [$method, $url, $payload]) {
            $this->{$method}($url, $payload)->assertForbidden();
        }

        $this->assertSame($before, $this->fingerprint($this->a['tenant']));
    }

    // ROLE-10
    public function test_admin_can_read_reports_and_resident_balances_but_not_change_money(): void
    {
        $this->actingAs($this->a['admin']);
        $house = $this->a['house']->id;

        foreach (['laporan/kas/2026-10', 'laporan/penghuni/2026-10', "laporan/penghuni/2026-10/rumah/{$house}", 'laporan/harian/2026-10', 'laporan/tahunan/2026', 'laporan/penggunaan-dana', 'laporan/kelompok', 'laporan/kas/2026-10/pdf', 'laporan/penghuni/2026-10/excel', 'admin/rumah', "admin/rumah/{$house}"] as $path) {
            $this->get("/griya-demo/{$path}")->assertOk();
        }

        // Saldo penghuni terlihat di daftar rumah admin.
        $this->assertStringContainsString('Warga Rahasia Griya Demo', $this->get('/griya-demo/admin/rumah')->getContent());
    }

    // ROLE-06
    public function test_staff_of_one_estate_are_strangers_in_another_estate(): void
    {
        $before = $this->fingerprint($this->b['tenant']);

        foreach ([$this->a['treasurer'], $this->a['admin']] as $user) {
            $this->asGuest()->actingAs($user);

            foreach (['bendahara', 'bendahara/kas', 'bendahara/warga', 'admin', 'admin/rumah', 'admin/pengguna', 'laporan/kas', 'laporan/penghuni/2026-10', 'laporan/kas/2026-10/pdf', 'malam/tidak-ada-sesi'] as $path) {
                $response = $path === 'malam/tidak-ada-sesi'
                    ? $this->post("/taman-sari/{$path}", ['date' => '2026-10-04', 'reason' => 'Uji'])
                    : $this->get("/taman-sari/{$path}");

                // Akun perumahan A tidak dikenal di perumahan B: diperlakukan seperti belum login.
                $this->assertSame(302, $response->status(), $path);
                $this->assertStringNotContainsString('Warga Rahasia Taman Sari', $response->getContent());
                $this->assertStringNotContainsString('Belanja rahasia Taman Sari', $response->getContent());

                if ($response->status() === 302) {
                    $response->assertRedirect('/taman-sari/login');
                }

                // Sesi login di perumahan sendiri tidak ikut rusak.
                $this->app['auth']->forgetGuards();
                $this->actingAs($user);
            }
        }

        $this->assertSame($before, $this->fingerprint($this->b['tenant']));
    }

    // ROLE-07
    public function test_ids_from_another_estate_never_work_in_urls_or_form_fields(): void
    {
        $beforeA = $this->fingerprint($this->a['tenant']);
        $beforeB = $this->fingerprint($this->b['tenant']);
        $b = $this->b;
        $uuid = fn () => (string) Str::uuid();

        // Bendahara A memakai ID milik perumahan B di alamat.
        $this->actingAs($this->a['treasurer']);

        foreach ([
            ['get', "bendahara/setoran/{$b['confirmed']->id}", []],
            ['get', "bendahara/warga/{$b['house']->id}", []],
            ['get', "bendahara/kas/{$b['expense']->id}/nota", []],
            ['get', "laporan/penghuni/2026-10/rumah/{$b['house']->id}", []],
            ['post', "bendahara/setoran/{$b['submitted']->id}/konfirmasi", ['received_amount' => 0]],
            ['post', "bendahara/kas/pinjaman/{$b['loan']->id}/cicilan", ['amount' => 1000, 'date' => '2026-10-07', 'client_uuid' => $uuid()]],
            ['post', "bendahara/koreksi/setoran/{$b['contribution']->id}", ['amount' => 1000, 'reason' => 'Uji']],
            ['post', "bendahara/koreksi/pengeluaran/{$b['expense']->id}", ['amount' => 1000, 'reason' => 'Uji']],
            ['post', "bendahara/koreksi/sesi/{$b['confirmed']->id}", ['amount' => 1000, 'reason' => 'Uji']],
        ] as [$method, $path, $payload]) {
            $response = $this->{$method}("/griya-demo/{$path}", $payload);
            $response->assertNotFound();
            $this->assertStringNotContainsString('Taman Sari', $response->getContent(), $path);
        }

        // ID perumahan B di isi form.
        $this->post('/griya-demo/bendahara/setoran/langsung', ['house_id' => $b['house']->id, 'amount' => 5000, 'date' => '2026-10-07', 'client_uuid' => $uuid()])->assertNotFound();

        foreach ([
            ['/griya-demo/bendahara/kas/pengeluaran', ['expense_category_id' => $b['category']->id, 'amount' => 5000, 'date' => '2026-10-07', 'description' => 'Uji', 'client_uuid' => $uuid()]],
            ['/griya-demo/bendahara/kas/pinjaman', ['lender_name' => 'Kas RT', 'purpose' => 'Uji', 'purpose_category_id' => $b['category']->id, 'principal' => 1000, 'borrowed_on' => '2026-10-07', 'disbursed_to_cash' => true, 'client_uuid' => $uuid()]],
            ['/griya-demo/malam/pengganti', ['date' => '2026-10-04', 'patrol_group_id' => $b['group']->id]],
        ] as [$url, $payload]) {
            $response = $this->from('/griya-demo/bendahara')->post($url, $payload);
            // Ditolak sebagai isian tidak sah atau tidak ditemukan; yang penting tidak pernah tersimpan.
            $this->assertTrue($response->status() === 404 || session()->has('errors'), "{$url} menerima ID perumahan lain");
            session()->forget('errors');
        }

        // Admin A.
        $this->asGuest()->actingAs($this->a['admin']);

        foreach ([
            ['get', "admin/rumah/{$b['house']->id}", []],
            ['put', "admin/rumah/{$b['house']->id}", ['block' => 'Z', 'number' => '99']],
            ['delete', "admin/rumah/{$b['house']->id}", []],
            ['put', "admin/penghuni/{$b['occupancy']->id}", ['resident_name' => 'Diubah']],
            ['post', "admin/rumah/{$b['house']->id}/ganti-penghuni", ['resident_name' => 'Baru', 'moved_on' => '2026-10-07']],
            ['put', "admin/saldo-awal/penghuni/{$b['occupancy']->id}", ['amount' => 9000]],
            ['put', "admin/pengguna/{$b['treasurer']->id}", ['name' => 'Diubah', 'phone' => '081399999999', 'roles' => ['admin']]],
            ['put', "admin/pengguna/{$b['treasurer']->id}/pin", ['pin' => '111111', 'pin_confirmation' => '111111']],
            ['put', "admin/pengguna/{$b['treasurer']->id}/status", ['is_active' => false]],
            ['get', "admin/kelompok/{$b['group']->id}", []],
            ['put', "admin/kelompok/{$b['group']->id}", ['weekday' => 1]],
            ['put', "admin/kelompok/{$b['group']->id}/pin", ['pin' => '111111', 'pin_confirmation' => '111111']],
            ['delete', "admin/kelompok/{$b['group']->id}", []],
            ['post', "admin/kelompok/{$b['group']->id}/anggota", ['name' => 'Penyusup']],
            ['put', "admin/anggota-ronda/{$b['member']->id}", ['name' => 'Diubah']],
            ['delete', "admin/anggota-ronda/{$b['member']->id}", []],
            ['put', "admin/periode-ronda/{$b['period']->id}", ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-31']],
            ['post', "admin/periode-ronda/{$b['period']->id}/kelompok", ['weekday' => 2]],
            ['put', "admin/kategori/{$b['category']->id}", ['name' => 'Diubah']],
        ] as [$method, $path, $payload]) {
            $response = $this->{$method}("/griya-demo/{$path}", $payload);
            $response->assertNotFound();
            $this->assertStringNotContainsString('Taman Sari', $response->getContent(), $path);
        }

        // Petugas ronda A: sesi dan rumah perumahan B.
        $this->asPatrol();
        $this->postJson("/griya-demo/ronda/sesi/{$b['open']->id}/sync", ['entries' => []])->assertNotFound();
        $this->postJson("/griya-demo/ronda/sesi/{$b['open']->id}/serah")->assertNotFound();
        $this->get("/griya-demo/ronda/riwayat/{$b['confirmed']->id}")->assertNotFound();
        $this->postJson("/griya-demo/ronda/sesi/{$this->a['open']->id}/sync", ['entries' => [['client_uuid' => $uuid(), 'house_id' => $b['house']->id, 'amount' => 1000, 'updated_at' => now()->toIso8601String()]]])
            ->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame($beforeA, $this->fingerprint($this->a['tenant']));
        $this->assertSame($beforeB, $this->fingerprint($this->b['tenant']));
    }

    // ROLE-08
    public function test_patrol_account_cannot_reach_resident_balances(): void
    {
        $this->asPatrol();
        $house = $this->a['house']->id;

        foreach (['bendahara', 'bendahara/warga', "bendahara/warga/{$house}", 'admin/rumah', "admin/rumah/{$house}", 'laporan/penghuni/2026-10', "laporan/penghuni/2026-10/rumah/{$house}", 'laporan/penghuni/2026-10/pdf', 'laporan/tahunan/2026/excel'] as $path) {
            $response = $this->get("/griya-demo/{$path}");
            $this->assertContains($response->status(), [302, 403], $path);
            $this->assertStringNotContainsString('Warga Rahasia', $response->getContent());
        }

        // Layar petugas sendiri tidak membawa saldo atau tunggakan.
        foreach (['ronda', 'ronda/input', 'ronda/serah', 'ronda/riwayat'] as $path) {
            $content = $this->get("/griya-demo/{$path}")->getContent();

            foreach (['balance', 'arrears', 'opening_balance', 'tunggak'] as $forbidden) {
                $this->assertStringNotContainsStringIgnoringCase($forbidden, $content, "{$path}: {$forbidden}");
            }
        }
    }

    // ROLE-09
    public function test_public_cannot_download_per_resident_exports(): void
    {
        foreach (['laporan/penghuni/2026-10/pdf', 'laporan/penghuni/2026-10/excel', 'laporan/tahunan/2026/pdf', 'laporan/tahunan/2026/excel', 'laporan/kas/2026-10/pdf', 'laporan/kas/2026-10/excel', 'laporan/penghuni/2026-10', "laporan/penghuni/2026-10/rumah/{$this->a['house']->id}"] as $path) {
            $response = $this->asGuest()->get("/griya-demo/{$path}");
            $response->assertRedirect('/griya-demo/login');
            $this->assertStringNotContainsString('Warga Rahasia', $response->getContent());
        }

        // Halaman warga yang memang publik tidak memuat data per rumah.
        $info = $this->get('/griya-demo/info')->assertOk()->getContent();
        $this->assertStringNotContainsString('Warga Rahasia', $info);
    }

    // ROLE-12
    public function test_receipt_photo_is_only_served_to_the_treasurer_of_its_own_estate(): void
    {
        Storage::fake();
        $this->actingAs($this->a['treasurer'])->post('/griya-demo/bendahara/kas/pengeluaran', [
            'expense_category_id' => $this->a['category']->id, 'amount' => 15000, 'date' => '2026-10-07', 'description' => 'Semen', 'client_uuid' => (string) Str::uuid(),
            'receipt' => UploadedFile::fake()->image('nota.jpg', 600, 800),
        ])->assertSessionHasNoErrors();

        $expense = $this->context->run($this->a['tenant'], fn () => CashTransaction::query()->where('amount', 15000)->sole());
        $path = $expense->receipt_path;
        $this->assertNotNull($path);
        // Nama acak di folder perumahan, bukan nama asli berkas.
        $this->assertStringStartsWith("tenants/{$this->a['tenant']->id}/receipts/", $path);
        $this->assertStringNotContainsString('nota', $path);
        $url = "/griya-demo/bendahara/kas/{$expense->id}/nota";

        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->asGuest()->get($url)->assertRedirect('/griya-demo/login');
        $this->asPatrol()->get($url)->assertRedirect();
        $this->asGuest()->actingAs($this->a['admin'])->get($url)->assertForbidden();
        // Bendahara perumahan lain: lewat slug sendiri maupun slug pemilik nota.
        $this->asGuest()->actingAs($this->b['treasurer'])->get("/taman-sari/bendahara/kas/{$expense->id}/nota")->assertNotFound();
        $this->asGuest()->actingAs($this->b['treasurer'])->get($url)->assertRedirect('/griya-demo/login');

        // Tidak ada jalan pintas lewat alamat berkas langsung.
        foreach (["/storage/{$path}", "/{$path}", "/storage/app/private/{$path}"] as $direct) {
            $this->asGuest()->get($direct)->assertNotFound();
        }
    }

    // SEC-01
    public function test_every_write_endpoint_rejects_an_empty_request(): void
    {
        $user = User::factory()->forTenant($this->a['tenant'])->create(['name' => 'Rangkap', 'phone' => '081200000009', 'roles' => ['admin', 'treasurer']]);
        $before = $this->fingerprint($this->a['tenant']);
        $ids = [
            'session' => $this->a['submitted']->id, 'loan' => $this->a['loan']->id, 'contribution' => $this->a['contribution']->id, 'transaction' => $this->a['expense']->id,
            'house' => $this->a['house']->id, 'occupancy' => $this->a['occupancy']->id, 'category' => $this->a['category']->id, 'user' => $this->a['treasurer']->id,
            'period' => $this->a['period']->id, 'group' => $this->a['group']->id, 'member' => $this->a['member']->id,
        ];
        // Tanpa isian memang sah: keluar, dan mengembalikan pesan WA ke format bawaan.
        // Serah atas nama kelompok (T-71) tidak punya isian: sesi yang sudah diserahkan dikembalikan
        // apa adanya, sama seperti serah oleh petugas. Syarat rumah dan daftar hadir tetap dijaga (SubmitOnBehalfTest).
        $allowedEmpty = ['logout', 'admin.settings.whatsapp', 'treasurer.deposits.submit-on-behalf'];
        $checked = 0;

        foreach ($this->tenantRoutes() as $route) {
            $method = strtolower(collect($route->methods())->reject(fn (string $verb) => $verb === 'HEAD')->first());
            $name = $route->getName();

            if (! in_array($method, ['post', 'put', 'patch'], true) || in_array($name, [...self::PUBLIC_ROUTES, ...$allowedEmpty], true) || in_array('patrol', $route->gatherMiddleware(), true)) {
                continue;
            }

            $url = '/'.preg_replace_callback('/\{(\w+)\}/', fn (array $match) => $match[1] === 'tenant' ? 'griya-demo' : (string) ($ids[$match[1]] ?? 1), $route->uri());
            $response = $this->actingAs($user)->from('/griya-demo/admin')->{$method}($url, []);

            $this->assertContains($response->status(), [302, 422], "{$name}: status {$response->status()}");
            $response->assertSessionHasErrors();
            $checked++;
        }

        $this->assertGreaterThan(35, $checked);
        $this->assertSame($before, $this->fingerprint($this->a['tenant']));
    }

    // SEC-02
    public function test_write_requests_without_a_csrf_token_are_refused(): void
    {
        // Middleware CSRF terpasang di semua rute web dan tidak ada rute yang dikecualikan.
        $csrf = PreventRequestForgery::class;
        $this->assertContains($csrf, $this->app->make(Kernel::class)->getMiddlewareGroups()['web']);

        foreach ($this->tenantRoutes() as $route) {
            $this->assertNotContains($csrf, $route->excludedMiddleware(), (string) $route->getName());
        }

        // Saat test, pemeriksaan token dilewati framework; di sini dijalankan seperti di produksi.
        $middleware = new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };

        foreach (['POST', 'PUT', 'DELETE'] as $verb) {
            $request = Request::create('/griya-demo/bendahara/kas/pengeluaran', $verb, ['amount' => 5000]);
            $request->setLaravelSession($this->app['session.store']);

            try {
                $middleware->handle($request, fn () => $this->fail("{$verb} tanpa token CSRF lolos."));
                $this->fail("{$verb} tanpa token CSRF seharusnya ditolak.");
            } catch (TokenMismatchException) {
                $this->addToAssertionCount(1);
            }
        }

        // Dengan token yang benar, permintaan diteruskan.
        $this->app['session.store']->regenerateToken();
        $request = Request::create('/griya-demo/bendahara/kas/pengeluaran', 'POST', ['_token' => $this->app['session.store']->token()]);
        $request->setLaravelSession($this->app['session.store']);
        $this->assertSame('lolos', $middleware->handle($request, fn () => response('lolos'))->getContent());
    }

    // SEC-08
    public function test_responses_carry_security_headers_and_secure_cookies_in_production_settings(): void
    {
        foreach (['/griya-demo/login', '/griya-demo/info', '/griya-demo/halaman-tidak-ada'] as $url) {
            $response = $this->get($url);
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertNull($response->headers->get('Strict-Transport-Security'), 'HSTS hanya untuk HTTPS');
        }

        // Produksi: HTTPS + SESSION_SECURE_COOKIE=true + APP_DEBUG=false.
        config(['session.secure' => true, 'app.debug' => false]);
        $response = $this->get('https://localhost/griya-demo/login');
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        $cookies = collect($response->headers->getCookies());
        $this->assertGreaterThanOrEqual(2, $cookies->count());

        foreach ($cookies as $cookie) {
            $this->assertTrue($cookie->isSecure(), "{$cookie->getName()} tidak Secure");
        }

        $this->assertTrue($cookies->first(fn ($cookie) => $cookie->getName() === config('session.cookie'))->isHttpOnly());
        // Contoh konfigurasi tidak boleh membawa rahasia sungguhan.
        $example = File::get(base_path('.env.example'));

        foreach (['WA_GATEWAY_TOKEN', 'CLOUDFLARE_TUNNEL_TOKEN', 'DB_PASSWORD', 'APP_KEY'] as $secret) {
            $this->assertMatchesRegularExpression("/^#?\s*{$secret}=(|secret|password|guyub)\s*$/mi", $example, "{$secret} di .env.example harus kosong atau nilai contoh");
        }
    }

    // SEC-09
    public function test_every_domain_model_is_scoped_to_its_estate(): void
    {
        $models = collect(File::files(app_path('Models')))->map(fn (SplFileInfo $file) => 'App\\Models\\'.$file->getBasename('.php'));
        $this->assertGreaterThanOrEqual(17, $models->count());

        foreach ($models as $model) {
            if ($model === Tenant::class) {
                continue;
            }

            $this->assertContains(BelongsToTenant::class, class_uses_recursive($model), "{$model} tidak memakai BelongsToTenant");
        }

        // Scope tenant hanya boleh dimatikan di tempat yang beralasan tertulis.
        $allowed = ['app/Services/ContributionSyncService.php'];
        $found = collect(File::allFiles(app_path()))
            ->filter(fn (SplFileInfo $file) => preg_match('/withoutGlobalScope|withoutTenant/', $file->getContents()) === 1)
            ->map(fn (SplFileInfo $file) => 'app/'.str_replace('\\', '/', $file->getRelativePathname()))
            ->reject(fn (string $path) => str_ends_with($path, 'Tenancy/BelongsToTenant.php') || str_ends_with($path, 'Tenancy/TenantScope.php'))
            ->values()
            ->all();
        $this->assertSame($allowed, $found);

        // Tidak ada query mentah ke tabel domain di controller (harus lewat model ter-scope).
        foreach (File::allFiles(app_path('Http')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/DB::table\(|DB::select\(|DB::statement\(/', $file->getContents(), $file->getRelativePathname());
        }

        // Bukti nyata: tanpa perumahan aktif query ditolak (bukan mengembalikan semua baris), dan tiap perumahan hanya melihat miliknya.
        foreach ([House::class, Occupancy::class, CashTransaction::class, Contribution::class, PatrolSession::class, Loan::class, User::class, PatrolGroup::class, ExpenseCategory::class] as $model) {
            try {
                $model::query()->count();
                $this->fail("{$model} terbaca tanpa perumahan aktif");
            } catch (TenantNotSetException) {
                $this->addToAssertionCount(1);
            }

            $own = $this->context->run($this->a['tenant'], fn () => $model::query()->pluck('tenant_id')->unique()->all());
            $this->assertSame([$this->a['tenant']->id], $own, $model);
        }
    }
}
