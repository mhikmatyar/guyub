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
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookClosingService;
use App\Services\PublicInfoService;
use App\Services\ReportPdfService;
use App\Support\PublicInfoAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicInfoTest extends TestCase
{
    use RefreshDatabase;

    private const INFO = '/griya-demo/info';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 5 Desember 2026; mulai pakai 1 Oktober. Oktober sudah tutup buku, November belum.
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Asri', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);

        $this->inTenant(function (): void {
            $jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 1)->create();
            $fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
            $konsumsi = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);
            $loan = Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-10-01', 'purpose_category_id' => $fasum->id]);
            PolicyNote::query()->create(['body' => '±80% jimpitan untuk fasum sesuai rapat warga.', 'effective_from' => '2026-10-01']);

            $rina = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '07']))->between('2026-10-01')->create(['resident_name' => 'Bu Rina']);
            $telat = Occupancy::factory()->for(House::factory()->create(['block' => 'B', 'number' => '01']))->between('2026-10-01')->create(['resident_name' => 'Pak Telat']);

            // Oktober: saldo awal 2.000.000, masuk 60.000, keluar 100.000 → saldo akhir 1.960.000.
            $this->cash('2026-10-01', CashKind::OpeningBalance, 2000000, description: 'Saldo awal kas');
            $this->cash('2026-10-10', CashKind::PatrolDeposit, 60000, description: 'Jimpitan Kelompok 1');
            $this->cash('2026-10-20', CashKind::Expense, 100000, CashDirection::Out, 'Semen pos ronda', ['expense_category_id' => $fasum->id]);

            foreach (range(1, 31) as $day) {
                PatrolSession::factory()->noSession('Libur')->create(['date' => sprintf('2026-10-%02d', $day)]);
            }

            $this->app->make(BookClosingService::class)->close('2026-10', $this->treasurer);

            // Desember (bulan berjalan): masuk 17.000, keluar 520.000 → saldo 1.457.000.
            $session = PatrolSession::factory()->create(['date' => '2026-12-03', 'patrol_group_id' => $group->id, 'status' => PatrolSessionStatus::Confirmed, 'recorded_total' => 2000, 'received_amount' => 2000, 'difference' => 0]);
            Contribution::factory()->forOccupancy($rina)->for($jimpitan, 'duesType')->create(['date' => '2026-12-03', 'amount' => 2000, 'patrol_session_id' => $session->id]);
            Contribution::factory()->forOccupancy($telat)->for($jimpitan, 'duesType')->create(['date' => '2026-12-03', 'amount' => 0, 'patrol_session_id' => $session->id]);

            $this->cash('2026-12-02', CashKind::DirectDeposit, 15000, description: 'Setoran langsung A-07 · titip Bu Rina');
            $this->cash('2026-12-03', CashKind::PatrolDeposit, 2000, description: 'Jimpitan Kelompok 1', extra: ['patrol_session_id' => $session->id]);
            $this->cash('2026-12-04', CashKind::Expense, 20000, CashDirection::Out, 'Kopi dan gorengan', ['expense_category_id' => $konsumsi->id]);
            $this->cash('2026-12-04', CashKind::LoanRepayment, 500000, CashDirection::Out, 'Cicilan pinjaman Kas Bapak-bapak · gapura', ['loan_id' => $loan->id]);
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function cash(string $date, CashKind $kind, int $amount, CashDirection $direction = CashDirection::In, string $description = '', array $extra = []): CashTransaction
    {
        return CashTransaction::factory()->create(['date' => $date, 'direction' => $direction, 'kind' => $kind, 'amount' => $amount, 'description' => $description, ...$extra]);
    }

    private function protect(string $code = 'griya2026'): void
    {
        $this->tenant->forceFill(['public_access_code' => Hash::make($code)])->save();
    }

    // F12-01
    public function test_guest_sees_cash_totals_without_logging_in(): void
    {
        $this->get(self::INFO)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Info')
            ->where('tenant.name', 'Griya Asri')
            ->where('auth.user', null)
            ->where('overview.month', '2026-12')
            ->where('overview.is_current', true)
            ->where('overview.closing.closed', false)
            ->where('overview.summary', ['opening' => 1960000, 'in' => 17000, 'out' => 520000, 'closing' => 1457000])
            ->where('overview.income_nights', ['with' => 1, 'of' => 5]));
    }

    // F12-02
    public function test_page_shows_fund_usage_policy_note_and_remaining_loan(): void
    {
        $this->get(self::INFO)->assertInertia(fn (Assert $page) => $page
            // Cicilan pinjaman dihitung ke keperluannya (fasum); persentase berjumlah 100.
            ->where('overview.usage', [
                ['name' => 'Pembangunan fasum', 'amount' => 500000, 'percent' => 96],
                ['name' => 'Konsumsi ronda', 'amount' => 20000, 'percent' => 4],
            ])
            ->where('overview.policy_notes', ['±80% jimpitan untuk fasum sesuai rapat warga.'])
            ->where('overview.loan_repayments', 500000)
            ->where('overview.loans.0.lender', 'Kas Bapak-bapak')
            ->where('overview.loans.0.outstanding', 1000000));
    }

    // F12-03
    public function test_only_the_current_month_and_closed_months_can_be_chosen(): void
    {
        $this->get(self::INFO)->assertInertia(fn (Assert $page) => $page->where('months', ['2026-12', '2026-10']));

        // Oktober sudah tutup buku: angkanya dari potret.
        $this->get(self::INFO.'/2026-10')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('overview.month', '2026-10')
            ->where('overview.is_current', false)
            ->where('overview.closing.closed', true)
            ->where('overview.closing.revised', false)
            ->where('overview.summary', ['opening' => 0, 'in' => 2060000, 'out' => 100000, 'closing' => 1960000])
            ->where('overview.loans.0.outstanding', 1500000));

        // November belum tutup buku dan bukan bulan berjalan; bulan di luar pembukuan juga tidak ada.
        $this->get(self::INFO.'/2026-11')->assertNotFound();
        $this->get(self::INFO.'/2026-11/pdf')->assertNotFound();
        $this->get(self::INFO.'/2026-09')->assertNotFound();
        $this->get(self::INFO.'/2027-01')->assertNotFound();
    }

    // F12-04
    public function test_no_per_house_data_reaches_the_browser(): void
    {
        foreach ([self::INFO, self::INFO.'/2026-10'] as $url) {
            $response = $this->get($url)->assertOk();
            $html = $response->getContent();

            foreach (['Bu Rina', 'Pak Telat', 'A-07', 'B-01', 'resident', 'occupanc', 'arrears', 'house_id'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $html, $forbidden);
            }

            $props = $response->viewData('page')['props'];
            $this->assertEqualsCanonicalizing(['month', 'is_current', 'closing', 'summary', 'loan_repayments', 'income_nights', 'usage', 'policy_notes', 'loans'], array_keys($props['overview']));
            $this->assertEqualsCanonicalizing(['date', 'group', 'total', 'houses_paid', 'houses_empty', 'status'], array_keys($props['lastDaily']));
        }
    }

    // F12-05
    public function test_access_code_is_asked_rejected_when_wrong_and_remembered_in_a_cookie_when_right(): void
    {
        $this->protect();
        $name = PublicInfoAccess::cookieName($this->tenant);

        // Tanpa kode: hanya form kode, tidak ada angka kas.
        $locked = $this->get(self::INFO)->assertOk();
        $locked->assertInertia(fn (Assert $page) => $page->component('Public/InfoLocked')->missing('overview')->missing('months')->missing('lastDaily'));
        $this->assertStringNotContainsString('1457000', $locked->getContent());
        $this->get(self::INFO.'/2026-10')->assertRedirect(self::INFO);
        $this->get(self::INFO.'/2026-12/pdf')->assertRedirect(self::INFO);

        // Kode salah ditolak, tanpa cookie.
        $wrong = $this->from(self::INFO)->post(self::INFO.'/kode', ['code' => 'salah123']);
        $wrong->assertRedirect(self::INFO)->assertSessionHasErrors(['code' => 'Kode akses salah. Tanyakan ke pengurus.']);
        $wrong->assertCookieMissing($name);
        $this->post(self::INFO.'/kode', ['code' => ''])->assertSessionHasErrors('code');

        // Kode benar: cookie 30 hari khusus perumahan ini.
        $right = $this->post(self::INFO.'/kode', ['code' => 'griya2026']);
        $right->assertRedirect(self::INFO)->assertSessionHasNoErrors()->assertCookie($name);
        $cookie = $right->getCookie($name);
        $this->assertSame('/griya-demo', $cookie->getPath());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $cookie->getExpiresTime(), 5);
        // Isi cookie bukan kodenya.
        $this->assertStringNotContainsString('griya2026', $cookie->getValue());

        $this->withCookie($name, $cookie->getValue())->get(self::INFO)->assertInertia(fn (Assert $page) => $page->component('Public/Info')->where('overview.summary.closing', 1457000));
        $this->withCookie($name, $cookie->getValue())->get(self::INFO.'/2026-12/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Kode diganti: cookie lama tidak berlaku lagi.
        $this->protect('kodebaru1');
        $this->withCookie($name, $cookie->getValue())->get(self::INFO)->assertInertia(fn (Assert $page) => $page->component('Public/InfoLocked'));
    }

    public function test_logged_in_staff_do_not_need_the_access_code(): void
    {
        $this->protect();

        $this->actingAs($this->treasurer)->get(self::INFO)->assertInertia(fn (Assert $page) => $page->component('Public/Info'));
    }

    // SEC-07
    public function test_access_code_is_stored_hashed_and_attempts_are_limited(): void
    {
        $admin = User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi']);
        $this->actingAs($admin)->post('/griya-demo/admin/pengaturan/info-warga', ['code' => 'griya2026'])->assertSessionHasNoErrors();

        $stored = $this->tenant->refresh()->public_access_code;
        $this->assertNotSame('griya2026', $stored);
        $this->assertTrue(Hash::check('griya2026', $stored));
        $this->assertArrayNotHasKey('public_access_code', $this->tenant->toArray());

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        foreach (range(1, 5) as $attempt) {
            $this->post(self::INFO.'/kode', ['code' => "tebak{$attempt}"])->assertSessionHasErrors(['code' => 'Kode akses salah. Tanyakan ke pengurus.']);
        }

        // Percobaan keenam ditolak walau kodenya benar.
        $blocked = $this->post(self::INFO.'/kode', ['code' => 'griya2026']);
        $blocked->assertSessionHasErrors(['code' => 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.']);
        $blocked->assertCookieMissing(PublicInfoAccess::cookieName($this->tenant));

        // Setelah jeda, kode benar diterima lagi.
        $this->travel(6)->minutes();
        $this->post(self::INFO.'/kode', ['code' => 'griya2026'])->assertSessionHasNoErrors()->assertCookie(PublicInfoAccess::cookieName($this->tenant));
    }

    // F12-06
    public function test_last_daily_report_is_a_summary_of_the_latest_handed_over_session(): void
    {
        // Sesi yang masih berjalan belum jadi laporan.
        $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-12-04', 'status' => PatrolSessionStatus::Open, 'recorded_total' => 99000]));

        $this->get(self::INFO)->assertInertia(fn (Assert $page) => $page->where('lastDaily', [
            'date' => '2026-12-03',
            'group' => 'Kelompok 1',
            'total' => 2000,
            'houses_paid' => 1,
            'houses_empty' => 1,
            'status' => 'sudah diterima bendahara',
        ]));
    }

    // F12-07
    public function test_monthly_pdf_downloads_without_per_house_data(): void
    {
        $response = $this->get(self::INFO.'/2026-12/pdf');
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('laporan-kas-2026-12-griya-demo.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $html = $this->inTenant(fn () => view('reports.pdf.cash', $this->app->make(ReportPdfService::class)->viewData([
            'report' => $this->app->make(PublicInfoService::class)->cashReport('2026-12'),
            'treasurer' => 'Bu Sari',
        ]))->render());

        $this->assertStringContainsString('Laporan Kas Jimpitan', $html);
        $this->assertStringContainsString('Setoran langsung warga', $html);
        $this->assertStringContainsString('15.000', $html);
        $this->assertStringContainsString('Rp 1.457.000', $html);

        foreach (['A-07', 'B-01', 'Bu Rina', 'Pak Telat', 'titip'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html, $forbidden);
        }

        // Laporan bendahara tetap menyebut rumahnya.
        $rows = $this->actingAs($this->treasurer)->get('/griya-demo/laporan/kas/2026-12')->viewData('page')['props']['report']['rows'];
        $this->assertContains('Setoran langsung A-07 · titip Bu Rina', array_column($rows, 'description'));
    }

    // F12-08
    public function test_another_housing_estate_only_shows_its_own_numbers(): void
    {
        $other = Tenant::factory()->create(['name' => 'Taman Sari', 'slug' => 'taman-sari', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-12-01']);
        $this->context->run($other, fn () => $this->cash('2026-12-01', CashKind::OpeningBalance, 777000, description: 'Saldo awal kas'));

        $this->get('/taman-sari/info')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('tenant.name', 'Taman Sari')
            ->where('months', ['2026-12'])
            ->where('overview.summary', ['opening' => 0, 'in' => 777000, 'out' => 0, 'closing' => 777000])
            ->where('overview.usage', [])
            ->where('overview.loans', [])
            ->where('lastDaily', null));

        $this->get(self::INFO)->assertInertia(fn (Assert $page) => $page->where('overview.summary.closing', 1457000));
        $this->get('/taman-sari/info/2026-10')->assertNotFound();

        // Kode akses satu perumahan tidak membuka perumahan lain.
        $this->protect();
        $other->forceFill(['public_access_code' => Hash::make('tamansari')])->save();
        $cookie = $this->post(self::INFO.'/kode', ['code' => 'griya2026'])->getCookie(PublicInfoAccess::cookieName($this->tenant));

        $this->withCookie(PublicInfoAccess::cookieName($other), $cookie->getValue())->get('/taman-sari/info')
            ->assertInertia(fn (Assert $page) => $page->component('Public/InfoLocked'));
        $this->post('/taman-sari/info/kode', ['code' => 'griya2026'])->assertSessionHasErrors('code');
    }

    public function test_estate_without_bookkeeping_shows_an_empty_state(): void
    {
        Tenant::factory()->create(['name' => 'Baru', 'slug' => 'baru', 'timezone' => 'Asia/Jakarta', 'go_live_date' => null]);

        $this->get('/baru/info')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Info')->where('lastDaily', null));
    }

    public function test_admin_sets_and_removes_the_access_code_from_settings(): void
    {
        $admin = User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi']);
        $url = '/griya-demo/admin/pengaturan/info-warga';

        $this->actingAs($admin)->get('/griya-demo/admin/pengaturan')->assertInertia(fn (Assert $page) => $page
            ->where('publicInfo.url', url('/griya-demo/info'))
            ->where('publicInfo.has_code', false));

        foreach (['abc' => 'terlalu pendek', 'ada spasi' => 'spasi', str_repeat('x', 33) => 'terlalu panjang'] as $code => $why) {
            $this->post($url, ['code' => $code])->assertSessionHasErrors('code', $why);
        }

        $this->assertNull($this->tenant->refresh()->public_access_code);

        $this->post($url, ['code' => 'griya2026'])->assertRedirect('/griya-demo/admin/pengaturan')->assertSessionHasNoErrors();
        $settings = $this->get('/griya-demo/admin/pengaturan');
        $settings->assertInertia(fn (Assert $page) => $page->where('publicInfo.has_code', true));
        $this->assertStringNotContainsString('griya2026', $settings->getContent());
        $this->assertStringNotContainsString($this->tenant->refresh()->public_access_code, $settings->getContent());

        $this->post($url, ['remove' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->tenant->refresh()->public_access_code);

        // Hanya admin.
        $this->actingAs($this->treasurer)->post($url, ['code' => 'bendahara1'])->assertForbidden();
        $this->assertNull($this->tenant->refresh()->public_access_code);
    }
}
