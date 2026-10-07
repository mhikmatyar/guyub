<?php

namespace Tests\Feature\Report;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookClosingService;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashReportTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = '/griya-demo/laporan/kas';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private User $admin;

    private PatrolGroup $group;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 5 Desember 2026; mulai pakai 1 Oktober.
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Asri', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi']);

        $this->inTenant(function (): void {
            $this->group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 1)->create();
            $fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
            $konsumsi = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);
            $this->loan = Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-10-01', 'purpose_category_id' => $fasum->id]);

            // Oktober: saldo awal 2.000.000, masuk 60.000, keluar 100.000 → saldo akhir 1.960.000.
            $this->cash('2026-10-01', CashKind::OpeningBalance, 2000000, description: 'Saldo awal kas');
            $this->cash('2026-10-10', CashKind::PatrolDeposit, 60000, description: 'Jimpitan Kelompok 1');
            $this->cash('2026-10-20', CashKind::Expense, 100000, CashDirection::Out, 'Semen pos ronda', ['expense_category_id' => $fasum->id]);

            // November: dua malam ronda, satu setoran langsung, dua pengeluaran, satu cicilan.
            $this->cash('2026-11-03', CashKind::PatrolDeposit, 48500, description: 'Jimpitan Kelompok 1');
            $this->cash('2026-11-03', CashKind::DirectDeposit, 15000, description: 'Setoran langsung A-07');
            $this->cash('2026-11-08', CashKind::Expense, 80000, CashDirection::Out, 'Cat pagar', ['expense_category_id' => $fasum->id]);
            $this->cash('2026-11-10', CashKind::PatrolDeposit, 51500, description: 'Jimpitan Kelompok 1');
            $this->cash('2026-11-15', CashKind::Expense, 20000, CashDirection::Out, 'Kopi dan gorengan', ['expense_category_id' => $konsumsi->id]);
            $this->cash('2026-11-25', CashKind::LoanRepayment, 500000, CashDirection::Out, 'Cicilan pinjaman Kas Bapak-bapak · Pembangunan gapura', ['loan_id' => $this->loan->id]);

            // Malam November: semua terisi kecuali 12 Nov (tidak ada ronda) dan 20 Nov (terlewat).
            foreach (range(1, 30) as $day) {
                $date = sprintf('2026-11-%02d', $day);

                if ($day === 12) {
                    PatrolSession::factory()->noSession('Hujan deras')->create(['date' => $date]);
                } elseif ($day !== 20) {
                    PatrolSession::factory()->create(['date' => $date, 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Confirmed, 'received_amount' => 0, 'difference' => 0]);
                }
            }

            foreach (range(1, 31) as $day) {
                PatrolSession::factory()->create(['date' => sprintf('2026-10-%02d', $day), 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Confirmed, 'received_amount' => 0, 'difference' => 0]);
            }
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function cash(string $date, CashKind $kind, int $amount, CashDirection $direction = CashDirection::In, string $description = 'Transaksi', array $extra = []): CashTransaction
    {
        return CashTransaction::factory()->create(['date' => $date, 'direction' => $direction, 'kind' => $kind, 'amount' => $amount, 'description' => $description, ...$extra]);
    }

    // F09-01
    public function test_monthly_cash_report_lists_date_description_in_out_and_running_balance(): void
    {
        $this->get(self::REPORT.'/2026-11')->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Cash')
            ->where('report.month', '2026-11')
            ->where('report.from', '2026-11-01')
            ->where('report.to', '2026-11-30')
            ->where('report.opening_balance', 1960000)
            ->has('report.rows', 8)
            ->where('report.rows.0.date', '2026-11-03')
            ->where('report.rows.0.description', 'Jimpitan Kelompok 1')
            ->where('report.rows.0.in', 48500)
            ->where('report.rows.0.out', 0)
            ->where('report.rows.0.balance', 2008500)
            ->where('report.rows.0.type', 'in')
            ->where('report.rows.1.description', 'Setoran langsung A-07')
            ->where('report.rows.1.balance', 2023500)
            // Pengeluaran diawali nama kategorinya.
            ->where('report.rows.2.description', 'Pembangunan fasum: Cat pagar')
            ->where('report.rows.2.out', 80000)
            ->where('report.rows.2.type', 'out')
            ->where('report.rows.2.balance', 1943500)
            ->where('report.rows.3.balance', 1995000)
            ->where('report.rows.5.description', 'Konsumsi ronda: Kopi dan gorengan')
            ->where('report.rows.5.balance', 1975000)
            ->where('report.rows.7.description', 'Cicilan pinjaman Kas Bapak-bapak · Pembangunan gapura')
            ->where('report.rows.7.balance', 1475000)
            ->where('months', ['2026-12', '2026-11', '2026-10'])
            ->where('signers.treasurer', 'Bu Sari'));
    }

    // F09-02
    public function test_summary_adds_up(): void
    {
        $summary = $this->get(self::REPORT.'/2026-11')->viewData('page')['props']['report']['summary'];

        $this->assertSame(['opening' => 1960000, 'in' => 115000, 'out' => 600000, 'closing' => 1475000], $summary);
        $this->assertSame($summary['closing'], $summary['opening'] + $summary['in'] - $summary['out']);
    }

    // F09-03
    public function test_opening_balance_equals_previous_month_closing_balance(): void
    {
        $october = $this->get(self::REPORT.'/2026-10')->viewData('page')['props']['report'];
        $november = $this->get(self::REPORT.'/2026-11')->viewData('page')['props']['report'];
        $december = $this->get(self::REPORT.'/2026-12')->viewData('page')['props']['report'];

        $this->assertSame(0, $october['summary']['opening']);
        $this->assertSame(1960000, $october['summary']['closing']);
        $this->assertSame($october['summary']['closing'], $november['summary']['opening']);
        $this->assertSame($november['summary']['closing'], $december['summary']['opening']);
        // Saldo awal kas tampil sebagai baris masuk di bulan pertama.
        $this->assertSame('Saldo awal kas', $october['rows'][0]['description']);
        $this->assertSame([], array_filter($december['rows'], fn (array $row) => $row['type'] !== 'night'));
    }

    // F09-04
    public function test_nights_without_a_session_appear_with_their_reason(): void
    {
        $rows = collect($this->get(self::REPORT.'/2026-11')->viewData('page')['props']['report']['rows']);

        $noSession = $rows->firstWhere('date', '2026-11-12');
        $this->assertSame('night', $noSession['type']);
        $this->assertSame('Tidak ada setoran — Hujan deras', $noSession['description']);
        $this->assertSame(0, $noSession['in']);
        $this->assertNull($noSession['balance']);

        $missed = $rows->firstWhere('date', '2026-11-20');
        $this->assertSame('Tidak ada setoran — belum ada keterangan', $missed['description']);

        // Tetap urut tanggal di antara transaksi.
        $this->assertSame(['2026-11-03', '2026-11-03', '2026-11-08', '2026-11-10', '2026-11-12', '2026-11-15', '2026-11-20', '2026-11-25'], $rows->pluck('date')->all());
    }

    // F09-05, F20-09b
    public function test_remaining_loan_and_fund_usage_are_in_the_summary(): void
    {
        $this->get(self::REPORT.'/2026-11')->assertInertia(fn (Assert $page) => $page
            ->has('report.loans', 1)
            ->where('report.loans.0.lender', 'Kas Bapak-bapak')
            ->where('report.loans.0.outstanding', 1000000)
            // Penggunaan dana: cicilan pinjaman gapura (500.000) dihitung ke keperluannya, fasum.
            ->where('report.usage', [
                ['name' => 'Pembangunan fasum', 'amount' => 580000, 'percent' => 97],
                ['name' => 'Konsumsi ronda', 'amount' => 20000, 'percent' => 3],
            ])
            ->where('report.income_nights', ['with' => 2, 'of' => 30]));

        // Oktober (sebelum cicilan): sisa pinjaman masih penuh, sama dengan hitungan per akhir bulan itu.
        $this->get(self::REPORT.'/2026-10')->assertInertia(fn (Assert $page) => $page->where('report.loans.0.outstanding', 1500000));

        // Sama dengan beranda bendahara (sisa per hari ini).
        $home = $this->get('/griya-demo/bendahara')->viewData('page')['props']['overview']['loans'];
        $this->assertSame(1000000, $home[0]['outstanding']);
        $this->assertSame($home[0]['outstanding'], $this->get(self::REPORT.'/2026-12')->viewData('page')['props']['report']['loans'][0]['outstanding']);
    }

    // F10-06b, F19-07b
    public function test_closed_month_reads_the_snapshot_and_is_labelled_revised_after_a_correction(): void
    {
        $this->get(self::REPORT.'/2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('report.closing', ['closed' => false, 'closed_at' => null, 'revised' => false, 'revised_at' => null, 'from_snapshot' => false]));

        $this->inTenant(fn () => $this->app->make(BookClosingService::class)->close('2026-10', $this->treasurer));

        $this->get(self::REPORT.'/2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('report.closing.closed', true)
            ->where('report.closing.revised', false)
            ->where('report.closing.from_snapshot', true)
            ->where('report.summary', ['opening' => 0, 'in' => 2060000, 'out' => 100000, 'closing' => 1960000])
            ->where('report.loans.0.outstanding', 1500000));

        // Angka ringkasan berasal dari potret: mengubah potret mengubah tampilan.
        $this->inTenant(function (): void {
            $closing = BookClosing::query()->sole();
            $closing->update(['snapshot' => array_replace_recursive($closing->snapshot, ['cash' => ['closing_balance' => 777]])]);
        });
        $this->get(self::REPORT.'/2026-10')->assertInertia(fn (Assert $page) => $page->where('report.summary.closing', 777));

        // Koreksi setelah tutup buku: label "direvisi", angka dihitung ulang dari transaksi.
        $expense = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->whereDate('date', '2026-10-20')->sole());
        $this->post("/griya-demo/bendahara/koreksi/pengeluaran/{$expense->id}", ['amount' => 90000, 'reason' => 'Salah baca nota'])->assertSessionHasNoErrors();

        $this->get(self::REPORT.'/2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('report.closing.closed', true)
            ->where('report.closing.revised', true)
            ->where('report.closing.from_snapshot', false)
            ->where('report.summary', ['opening' => 0, 'in' => 2060000, 'out' => 90000, 'closing' => 1970000]));
    }

    // F11-05b
    public function test_tenant_name_and_logo_are_available_for_the_report_header(): void
    {
        Storage::fake();
        $this->get(self::REPORT.'/2026-11')->assertInertia(fn (Assert $page) => $page->where('tenant.name', 'Griya Asri')->where('tenant.logo_url', null));

        auth()->logout();
        $this->flushSession();
        $this->actingAs($this->admin);
        $this->post('/griya-demo/admin/pengaturan/perumahan', ['name' => 'Griya Asri Sejahtera', 'logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertSessionHasNoErrors();

        // Admin juga bisa membuka laporan; kop memakai nama dan logo terbaru.
        $this->get(self::REPORT.'/2026-11')->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Cash')
            ->where('tenant.name', 'Griya Asri Sejahtera')
            ->where('tenant.logo_url', fn ($url) => is_string($url) && str_contains($url, '/griya-demo/logo'))
            ->where('backUrl', fn ($url) => str_ends_with($url, '/griya-demo/admin')));
    }

    public function test_report_without_month_opens_the_current_month_and_unknown_months_are_not_found(): void
    {
        $this->get(self::REPORT)->assertRedirect(self::REPORT.'/2026-12');

        // Sebelum mulai pakai, bulan depan, dan format ngawur.
        foreach (['2026-09', '2027-01', '2026-13', 'november'] as $month) {
            $this->get(self::REPORT.'/'.$month)->assertNotFound();
        }
    }

    // ROLE-03
    public function test_patrol_group_account_cannot_open_treasurer_admin_or_report_pages(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/griya-demo/login/kelompok', ['group_id' => $this->group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();
        // Akun kelompok memang sedang masuk.
        $this->get('/griya-demo/ronda')->assertOk();

        $urls = [
            '/griya-demo/bendahara', '/griya-demo/bendahara/setoran', '/griya-demo/bendahara/kas', '/griya-demo/bendahara/warga',
            '/griya-demo/admin', '/griya-demo/admin/rumah', '/griya-demo/admin/pengaturan',
            self::REPORT, self::REPORT.'/2026-11',
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/griya-demo/login');
        }

        $this->post('/griya-demo/bendahara/kas/tutup-buku', ['month' => '2026-10'])->assertRedirect('/griya-demo/login');
        $this->assertSame(0, $this->inTenant(fn () => BookClosing::query()->count()));
    }
}
