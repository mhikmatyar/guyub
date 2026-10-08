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
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReportPdfService;
use App\Services\ReportService;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EDGE-01 (teks panjang, karakter khusus, emoji, tag HTML) dan EDGE-02 (angka negatif, nol,
 * desimal, pemisah ribuan) di semua form, diuji langsung ke server tanpa bantuan validasi browser.
 */
class EdgeInputTest extends TestCase
{
    use RefreshDatabase;

    private const NASTY = '<script>alert("x")</script> Bu Rina & "Pak" O\'Neil 😀 ñ <b>tebal</b>';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private User $admin;

    private PatrolGroup $group;

    private PatrolSession $submitted;

    private PatrolSession $confirmed;

    private PatrolSession $open;

    private Occupancy $occupancy;

    private Contribution $contribution;

    private CashTransaction $expense;

    private ExpenseCategory $category;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-07 21:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi']);

        $this->context->run($this->tenant, function (): void {
            $jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            // 7 Oktober 2026 hari Rabu (weekday 3).
            $this->group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 3)->create();
            $member = PatrolMember::factory()->for($this->group, 'group')->create(['name' => 'Pak Anwar']);
            $this->category = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);
            $this->occupancy = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '01']))->between('2026-10-01')->create(['resident_name' => 'Bu Rina']);

            $this->confirmed = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Confirmed, 'recorded_total' => 2000, 'received_amount' => 2000, 'difference' => 0]);
            $this->contribution = Contribution::factory()->forOccupancy($this->occupancy)->for($jimpitan, 'duesType')->create(['date' => '2026-10-05', 'amount' => 2000, 'patrol_session_id' => $this->confirmed->id]);
            $this->submitted = PatrolSession::factory()->create(['date' => '2026-10-06', 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Submitted, 'recorded_total' => 0]);
            $this->open = PatrolSession::factory()->create(['date' => '2026-10-07', 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Open]);
            $this->open->attendees()->attach($member);

            CashTransaction::factory()->create(['date' => '2026-10-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1000000, 'description' => 'Saldo awal kas']);
            $this->expense = CashTransaction::factory()->create(['date' => '2026-10-03', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 20000, 'description' => 'Kopi', 'expense_category_id' => $this->category->id]);
            $this->loan = Loan::factory()->create(['principal' => 500000, 'borrowed_on' => '2026-10-01']);
        });
    }

    /**
     * Semua form yang menerima uang: [nama, aktor, method, url, field yang diperiksa, pembuat isian, nol boleh?, negatif boleh?].
     *
     * @return list<array{0: string, 1: User, 2: string, 3: string, 4: string, 5: callable, 6: bool, 7: bool}>
     */
    private function moneyForms(): array
    {
        $uuid = fn () => (string) Str::uuid();

        return [
            ['setoran langsung', $this->treasurer, 'post', '/griya-demo/bendahara/setoran/langsung', 'amount', fn ($v) => ['house_id' => $this->occupancy->house_id, 'amount' => $v, 'date' => '2026-10-07', 'client_uuid' => $uuid()], false, false],
            ['konfirmasi sesi', $this->treasurer, 'post', "/griya-demo/bendahara/setoran/{$this->submitted->id}/konfirmasi", 'received_amount', fn ($v) => ['received_amount' => $v, 'difference_note' => 'uji'], true, false],
            ['pengeluaran', $this->treasurer, 'post', '/griya-demo/bendahara/kas/pengeluaran', 'amount', fn ($v) => ['expense_category_id' => $this->category->id, 'amount' => $v, 'date' => '2026-10-07', 'description' => 'Uji', 'client_uuid' => $uuid()], false, false],
            ['pinjaman', $this->treasurer, 'post', '/griya-demo/bendahara/kas/pinjaman', 'principal', fn ($v) => ['lender_name' => 'Kas RT', 'purpose' => 'Uji', 'principal' => $v, 'borrowed_on' => '2026-10-07', 'disbursed_to_cash' => true, 'client_uuid' => $uuid()], false, false],
            ['cicilan pinjaman', $this->treasurer, 'post', "/griya-demo/bendahara/kas/pinjaman/{$this->loan->id}/cicilan", 'amount', fn ($v) => ['amount' => $v, 'date' => '2026-10-07', 'client_uuid' => $uuid()], false, false],
            ['koreksi setoran', $this->treasurer, 'post', "/griya-demo/bendahara/koreksi/setoran/{$this->contribution->id}", 'amount', fn ($v) => ['amount' => $v, 'reason' => 'Uji'], true, false],
            ['koreksi pengeluaran', $this->treasurer, 'post', "/griya-demo/bendahara/koreksi/pengeluaran/{$this->expense->id}", 'amount', fn ($v) => ['amount' => $v, 'reason' => 'Uji'], true, false],
            ['koreksi uang sesi', $this->treasurer, 'post', "/griya-demo/bendahara/koreksi/sesi/{$this->confirmed->id}", 'amount', fn ($v) => ['amount' => $v, 'reason' => 'Uji'], true, false],
            ['tarif jimpitan', $this->admin, 'post', '/griya-demo/admin/pengaturan/tarif', 'amount', fn ($v) => ['amount' => $v, 'effective_from' => '2026-11-01'], false, false],
            ['tombol nominal', $this->admin, 'post', '/griya-demo/admin/pengaturan/nominal', 'amounts.0', fn ($v) => ['amounts' => [$v]], false, false],
            ['saldo kas awal', $this->admin, 'put', '/griya-demo/admin/saldo-awal/kas', 'amount', fn ($v) => ['amount' => $v, 'reason' => 'Uji'], true, false],
            ['saldo awal penghuni', $this->admin, 'put', "/griya-demo/admin/saldo-awal/penghuni/{$this->occupancy->id}", 'amount', fn ($v) => ['amount' => $v, 'note' => 'Uji', 'reason' => 'Uji'], true, true],
            ['pinjaman awal', $this->admin, 'post', '/griya-demo/admin/saldo-awal/pinjaman', 'principal', fn ($v) => ['lender_name' => 'Kas RT', 'purpose' => 'Uji', 'principal' => $v, 'borrowed_on' => '2026-09-01'], false, false],
        ];
    }

    /**
     * Jumlah baris di tabel yang bisa berubah oleh form uang, untuk memastikan input ditolak tidak menulis apa pun.
     *
     * @return array<string, int|string>
     */
    private function fingerprint(): array
    {
        return [
            'cash' => DB::table('cash_transactions')->count().'/'.DB::table('cash_transactions')->sum('amount'),
            'contributions' => DB::table('contributions')->count().'/'.DB::table('contributions')->sum('amount'),
            'loans' => DB::table('loans')->count(),
            'rates' => DB::table('dues_rates')->count(),
            'audit' => DB::table('audit_logs')->count(),
            'confirmed' => DB::table('patrol_sessions')->where('status', 'confirmed')->count(),
            'openings' => (string) DB::table('occupancies')->sum('opening_balance'),
            'settings' => (string) DB::table('tenants')->value('settings'),
        ];
    }

    // EDGE-02
    public function test_money_fields_only_accept_whole_rupiah_amounts(): void
    {
        $before = $this->fingerprint();
        // Desimal, pemisah ribuan, notasi ilmiah, huruf, spasi, kosong, dan angka di luar batas.
        $invalid = ['12.5', '12,5', '1.000', '1,000', '1e3', 'abc', '5 00', 'Rp 500', '', '99999999999999999999', ['500']];

        foreach ($this->moneyForms() as [$name, $actor, $method, $url, $field, $payload, $zeroAllowed, $negativeAllowed]) {
            $values = [...$invalid, ...($negativeAllowed ? [] : ['-500', -1]), ...($zeroAllowed ? [] : ['0', 0])];

            foreach ($values as $value) {
                $response = $this->actingAs($actor)->from('/griya-demo/login')->{$method}($url, $payload($value));
                $response->assertSessionHasErrors($field, null, 'default');
                $this->assertSame($before, $this->fingerprint(), "{$name}: ".json_encode($value).' seharusnya tidak menyimpan apa pun');
            }
        }
    }

    // EDGE-02
    public function test_valid_whole_amounts_are_accepted_by_every_money_form(): void
    {
        foreach ($this->moneyForms() as [$name, $actor, $method, $url, $field, $payload]) {
            $this->actingAs($actor)->from('/griya-demo/login')->{$method}($url, $payload('2500'))
                ->assertSessionDoesntHaveErrors($field);
        }

        $this->assertSame(-7000, (int) tap(Occupancy::withoutGlobalScopes()->find($this->occupancy->id), fn () => $this->actingAs($this->admin)
            ->put("/griya-demo/admin/saldo-awal/penghuni/{$this->occupancy->id}", ['amount' => '-7000', 'note' => 'Tunggakan lama', 'reason' => 'Uji'])
            ->assertSessionHasNoErrors())->refresh()->opening_balance);
    }

    // EDGE-02 (layar petugas: catatan dikirim sebagai JSON)
    public function test_patrol_entries_reject_amounts_that_are_not_whole_rupiah(): void
    {
        $this->post('/griya-demo/login/kelompok', ['group_id' => $this->group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();

        $entry = fn (mixed $amount) => ['client_uuid' => (string) Str::uuid(), 'house_id' => $this->occupancy->house_id, 'amount' => $amount, 'updated_at' => now()->toIso8601String()];

        foreach ([-500, 12.5, '12.5', '1.000', '1,000', '1e3', 'abc', '', null, '99999999999', 10000001, [500]] as $amount) {
            $this->postJson("/griya-demo/ronda/sesi/{$this->open->id}/sync", ['entries' => [$entry($amount)]])
                ->assertOk()
                ->assertJsonPath('results.0.status', 'rejected');
        }

        $this->assertSame(0, DB::table('contributions')->where('patrol_session_id', $this->open->id)->count());

        // Nol = wadah kosong, sah; bilangan bulat tersimpan apa adanya.
        $this->postJson("/griya-demo/ronda/sesi/{$this->open->id}/sync", ['entries' => [$entry(0)]])->assertOk()->assertJsonMissingPath('results.0.message');
        // Catatan berikutnya diketuk beberapa detik kemudian (nilai terakhir yang menang).
        $this->travel(5)->seconds();
        $this->postJson("/griya-demo/ronda/sesi/{$this->open->id}/sync", ['entries' => [$entry(1500)]])->assertOk();
        $this->assertSame(1500, (int) DB::table('contributions')->where('patrol_session_id', $this->open->id)->value('amount'));
    }

    // EDGE-01
    public function test_special_characters_emoji_and_html_are_stored_as_text_and_shown_safely(): void
    {
        $this->actingAs($this->treasurer);
        $this->post('/griya-demo/bendahara/kas/pengeluaran', ['expense_category_id' => $this->category->id, 'amount' => 15000, 'date' => '2026-10-07', 'description' => self::NASTY, 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post('/griya-demo/bendahara/setoran/langsung', ['house_id' => $this->occupancy->house_id, 'amount' => 5000, 'date' => '2026-10-07', 'note' => self::NASTY, 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post('/griya-demo/malam/tidak-ada-sesi', ['date' => '2026-10-04', 'reason' => self::NASTY])->assertSessionHasNoErrors();
        $this->post("/griya-demo/bendahara/koreksi/pengeluaran/{$this->expense->id}", ['amount' => 21000, 'reason' => self::NASTY])->assertSessionHasNoErrors();

        $this->actingAs($this->admin);
        $this->post("/griya-demo/admin/kelompok/{$this->group->id}/anggota", ['name' => self::NASTY])->assertSessionHasNoErrors();
        $this->post('/griya-demo/admin/catatan-kebijakan', ['body' => self::NASTY, 'effective_from' => '2026-10-01'])->assertSessionHasNoErrors();
        $this->post('/griya-demo/admin/kategori', ['name' => '<i>Lain</i> & "lain" 😀'])->assertSessionHasNoErrors();
        $this->put("/griya-demo/admin/saldo-awal/penghuni/{$this->occupancy->id}", ['amount' => 1000, 'note' => self::NASTY, 'reason' => self::NASTY])->assertSessionHasNoErrors();

        // Tersimpan persis seperti diketik (termasuk emoji), tidak dipotong atau diubah.
        $this->context->run($this->tenant, function (): void {
            $this->assertSame(self::NASTY, CashTransaction::query()->where('amount', 15000)->sole()->description);
            $this->assertStringContainsString(self::NASTY, CashTransaction::query()->where('kind', CashKind::DirectDeposit)->sole()->description);
            $this->assertSame(self::NASTY, PatrolSession::query()->whereDate('date', '2026-10-04')->sole()->no_session_reason);
            $this->assertSame(self::NASTY, PatrolMember::query()->where('name', 'like', '<script>%')->sole()->name);
            $this->assertSame(self::NASTY, PolicyNote::query()->sole()->body);
            $this->assertSame('<i>Lain</i> & "lain" 😀', ExpenseCategory::query()->where('name', 'like', '<i>%')->sole()->name);
            $this->assertSame(self::NASTY, $this->occupancy->refresh()->opening_note);
        });

        // Halaman yang menampilkannya tidak pernah memuat tag itu sebagai HTML hidup.
        $this->actingAs($this->treasurer);

        foreach (['/griya-demo/bendahara/kas', '/griya-demo/laporan/kas/2026-10', '/griya-demo/laporan/harian/2026-10', '/griya-demo/laporan/penggunaan-dana', '/griya-demo/laporan/kelompok', '/griya-demo/info'] as $url) {
            $content = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert', $content, $url);
            $this->assertStringNotContainsString('<b>tebal</b>', $content, $url);
        }

        // PDF: templat Blade meng-escape isi.
        $html = $this->context->run($this->tenant, fn () => view('reports.pdf.cash', $this->app->make(ReportPdfService::class)->viewData([
            'report' => $this->app->make(ReportService::class)->cashMonthly('2026-10'),
            'treasurer' => self::NASTY,
        ]))->render());
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('&lt;script&gt;alert', $html);
        $this->get('/griya-demo/laporan/kas/2026-10/pdf')->assertOk();
        $this->get('/griya-demo/laporan/kas/2026-10/excel')->assertOk();
    }

    // EDGE-01
    public function test_text_longer_than_the_limit_is_rejected_with_a_message(): void
    {
        $long = fn (int $length) => str_repeat('a', $length);
        $uuid = fn () => (string) Str::uuid();

        $this->actingAs($this->treasurer);
        $this->post('/griya-demo/bendahara/kas/pengeluaran', ['expense_category_id' => $this->category->id, 'amount' => 15000, 'date' => '2026-10-07', 'description' => $long(151), 'client_uuid' => $uuid()])->assertSessionHasErrors('description');
        $this->post('/griya-demo/bendahara/setoran/langsung', ['house_id' => $this->occupancy->house_id, 'amount' => 5000, 'date' => '2026-10-07', 'note' => $long(151), 'client_uuid' => $uuid()])->assertSessionHasErrors('note');
        $this->post("/griya-demo/bendahara/setoran/{$this->submitted->id}/konfirmasi", ['received_amount' => 100, 'difference_note' => $long(501)])->assertSessionHasErrors('difference_note');
        $this->post("/griya-demo/bendahara/koreksi/pengeluaran/{$this->expense->id}", ['amount' => 21000, 'reason' => $long(256)])->assertSessionHasErrors('reason');
        $this->post('/griya-demo/bendahara/kas/pinjaman', ['lender_name' => $long(101), 'purpose' => $long(151), 'principal' => 1000, 'borrowed_on' => '2026-10-07', 'disbursed_to_cash' => true, 'note' => $long(501), 'client_uuid' => $uuid()])->assertSessionHasErrors(['lender_name', 'purpose', 'note']);
        $this->post('/griya-demo/malam/tidak-ada-sesi', ['date' => '2026-10-04', 'reason' => $long(256)])->assertSessionHasErrors('reason');

        $this->actingAs($this->admin);
        $this->post("/griya-demo/admin/kelompok/{$this->group->id}/anggota", ['name' => $long(101)])->assertSessionHasErrors('name');
        $this->post('/griya-demo/admin/kategori', ['name' => $long(61)])->assertSessionHasErrors('name');
        $this->post('/griya-demo/admin/catatan-kebijakan', ['body' => $long(1001), 'effective_from' => '2026-10-01'])->assertSessionHasErrors('body');
        $this->post('/griya-demo/admin/pengaturan/perumahan', ['name' => $long(101)])->assertSessionHasErrors('name');
        $this->post('/griya-demo/admin/pengaturan/pesan-wa', ['template' => $long(1001)])->assertSessionHasErrors('template');

        // Pesan galatnya berbahasa Indonesia.
        $errors = session('errors')->getBag('default')->all();
        $this->assertNotEmpty($errors);
        $this->assertDoesNotMatchRegularExpression('/\b(must|field|characters|greater|required)\b/i', implode(' ', $errors));

        // Tepat di batas masih diterima.
        $this->post('/griya-demo/admin/kategori', ['name' => $long(60)])->assertSessionHasNoErrors();
    }
}
