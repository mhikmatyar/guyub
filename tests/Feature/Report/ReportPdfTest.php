<?php

namespace Tests\Feature\Report;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Http\Controllers\Report\ReportPdfController;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Format;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportPdfTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Asri', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);
        User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Admin']);

        $this->inTenant(function (): void {
            $jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);
            $fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
            $rina = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '07']))->between('2026-11-01')->create(['resident_name' => 'Bu Rina']);
            Occupancy::factory()->for(House::factory()->create(['block' => 'B', 'number' => '01']))->between('2026-11-01')->create(['resident_name' => 'Pak Telat']);
            Contribution::factory()->forOccupancy($rina)->for($jimpitan, 'duesType')->create(['date' => '2026-11-03', 'amount' => 20000]);

            CashTransaction::factory()->create(['date' => '2026-11-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1250000, 'description' => 'Saldo awal kas']);
            CashTransaction::factory()->create(['date' => '2026-11-03', 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => 48500, 'description' => 'Jimpitan Kelompok 1']);
            CashTransaction::factory()->create(['date' => '2026-11-08', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 80000, 'description' => 'Cat pagar & kuas', 'expense_category_id' => $fasum->id]);
            Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-11-01']);
            PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-11-12']);
            PolicyNote::query()->create(['body' => '±80% jimpitan untuk fasum sesuai rapat warga.', 'effective_from' => '2026-11-01']);
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * HTML templat PDF dengan data yang sama seperti yang dipakai controller.
     *
     * @param  array<string, mixed>  $data
     */
    private function html(string $view, array $data): string
    {
        return $this->inTenant(fn () => view($view, $this->app->make(ReportPdfController::class)->viewData($data))->render());
    }

    // F09-13
    public function test_cash_report_downloads_as_a_pdf_named_after_month_and_tenant(): void
    {
        $response = $this->get('/griya-demo/laporan/kas/2026-11/pdf');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename=laporan-kas-2026-11-griya-demo.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertGreaterThan(5000, strlen($response->getContent()));
    }

    // F09-13
    public function test_cash_pdf_shows_the_same_numbers_as_the_screen(): void
    {
        $screen = $this->get('/griya-demo/laporan/kas/2026-11')->viewData('page')['props']['report'];
        $html = $this->html('reports.pdf.cash', [
            'report' => $this->inTenant(fn () => $this->app->make(ReportService::class)->cashMonthly('2026-11')),
            'treasurer' => 'Bu Sari',
        ]);

        // Kop, kolom, dan istilah Masuk/Keluar.
        foreach (['Griya Asri', 'Laporan Kas Jimpitan', 'November 2026', 'Belum tutup buku', 'Tanggal', 'Keterangan', 'Masuk', 'Keluar', 'Saldo', 'Ringkasan', 'Penggunaan dana', 'Bendahara', 'Ketua RT', 'Bu Sari'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }

        $this->assertStringNotContainsString('Kredit', $html);
        $this->assertStringNotContainsString('Debet', $html);

        // Setiap baris di layar ada di PDF dengan angka yang sama.
        foreach ($screen['rows'] as $row) {
            $this->assertStringContainsString(e($row['description']), $html);

            foreach (['in', 'out', 'balance'] as $column) {
                if ($row[$column]) {
                    $this->assertStringContainsString(Format::number($row[$column]), $html, "{$row['description']} {$column}");
                }
            }
        }

        $this->assertStringContainsString('Tidak ada setoran — Hujan deras', $html);
        $this->assertStringContainsString('Pembangunan fasum: Cat pagar &amp; kuas', $html);

        foreach ($screen['summary'] as $amount) {
            $this->assertStringContainsString(Format::rupiah($amount), $html);
        }

        $this->assertSame(1218500, $screen['summary']['closing']);
        $this->assertStringContainsString('Rp 1.218.500', $html);
        $this->assertStringContainsString('Sisa pinjaman ke Kas Bapak-bapak', $html);
        $this->assertStringContainsString('Rp 1.500.000', $html);
        $this->assertStringContainsString('80.000 · 100%', $html);
        $this->assertStringContainsString('Kebijakan: ±80% jimpitan untuk fasum sesuai rapat warga.', $html);
        $this->assertStringContainsString('Malam ada setoran 1/30', $html);
    }

    // F09-13
    public function test_resident_recap_pdf_matches_the_screen_and_respects_the_block_filter(): void
    {
        $response = $this->get('/griya-demo/laporan/penghuni/2026-11/pdf?blok=A');
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('rekap-penghuni-2026-11-blok-a-griya-demo.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $screen = $this->get('/griya-demo/laporan/penghuni/2026-11')->viewData('page')['props']['report'];
        $html = $this->html('reports.pdf.residents', ['report' => $this->inTenant(fn () => $this->app->make(ReportService::class)->residentMonthly('2026-11'))]);

        foreach (['Rekap Iuran per Penghuni', 'Rumah', 'Penghuni', 'Saldo awal', 'Setor', 'Kewajiban', 'Saldo akhir', 'Hari setor', 'Tertutup', 'Menunggak', 'Total', '2 penghuni'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }

        foreach ($screen['rows'] as $row) {
            $this->assertStringContainsString($row['house'], $html);
            $this->assertStringContainsString($row['resident'], $html);
            $this->assertStringContainsString(Format::number($row['contributed']), $html);
            $this->assertStringContainsString(Format::signed($row['closing_balance']), $html);
        }

        // Bu Rina: 20.000 − 15.000 = +5.000; Pak Telat: −15.000; total −10.000.
        $this->assertStringContainsString('+5.000', $html);
        $this->assertStringContainsString('−15.000', $html);
        $this->assertStringContainsString(Format::signed($screen['totals']['closing_balance']), $html);
        $this->assertSame(-10000, $screen['totals']['closing_balance']);

        // Filter blok: hanya Blok A.
        $blockA = $this->html('reports.pdf.residents', ['report' => $this->inTenant(fn () => $this->app->make(ReportService::class)->residentMonthly('2026-11', 'A'))]);
        $this->assertStringContainsString('Blok A', $blockA);
        $this->assertStringContainsString('Bu Rina', $blockA);
        $this->assertStringNotContainsString('Pak Telat', $blockA);
    }

    public function test_yearly_report_downloads_as_a_landscape_pdf_with_the_matrix(): void
    {
        $response = $this->get('/griya-demo/laporan/tahunan/2026/pdf');
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('laporan-tahunan-2026-griya-demo.pdf', $response->headers->get('Content-Disposition'));
        // A4 mendatar: lebar 841,89pt × tinggi 595,28pt.
        $this->assertMatchesRegularExpression('/MediaBox \[0(\.0+)? 0(\.0+)? 841\.\d+ 595\.\d+\]/', $response->getContent());

        $html = $this->html('reports.pdf.yearly', ['report' => $this->inTenant(fn () => $this->app->make(ReportService::class)->yearly(2026))]);

        foreach (['Laporan Tahunan Jimpitan', 'Tahun 2026', 'Kas tahunan', 'Jimpitan lewat ronda', 'Setoran langsung', 'Saldo kas akhir', 'Iuran per penghuni', 'Jan', 'Des', 'Total setor', 'Bu Rina', 'Rp 1.218.500'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
    }

    public function test_logo_is_embedded_in_the_pdf_header(): void
    {
        Storage::fake();
        $path = UploadedFile::fake()->image('logo.png', 80, 80)->store("tenants/{$this->tenant->id}/logo");
        $this->tenant->mergeSettings(['logo_path' => $path])->save();

        $html = $this->html('reports.pdf.cash', ['report' => $this->inTenant(fn () => $this->app->make(ReportService::class)->cashMonthly('2026-11')), 'treasurer' => null]);

        $this->assertStringContainsString('<img src="data:image/png;base64,', $html);
        $this->get('/griya-demo/laporan/kas/2026-11/pdf')->assertOk();
    }

    public function test_pdf_export_follows_the_same_access_and_month_rules_as_the_reports(): void
    {
        foreach (['/griya-demo/laporan/kas/2026-10/pdf', '/griya-demo/laporan/penghuni/2027-01/pdf', '/griya-demo/laporan/tahunan/2025/pdf'] as $url) {
            $this->get($url)->assertNotFound();
        }

        // Admin boleh; tamu ke halaman login.
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::query()->withoutGlobalScopes()->where('name', 'Pak Admin')->sole());
        $this->get('/griya-demo/laporan/kas/2026-11/pdf')->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        foreach (['/griya-demo/laporan/kas/2026-11/pdf', '/griya-demo/laporan/penghuni/2026-11/pdf', '/griya-demo/laporan/tahunan/2026/pdf'] as $url) {
            $this->get($url)->assertRedirect('/griya-demo/login');
        }
    }
}
