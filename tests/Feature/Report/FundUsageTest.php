<?php

namespace Tests\Feature\Report;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CashService;
use App\Services\FundUsageService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FundUsageTest extends TestCase
{
    use RefreshDatabase;

    private const USAGE = '/griya-demo/laporan/penggunaan-dana';

    private Tenant $tenant;

    private TenantContext $context;

    private ExpenseCategory $fasum;

    private ExpenseCategory $konsumsi;

    private ExpenseCategory $lainnya;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $this->fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum', 'sort' => 1]);
            ExpenseCategory::factory()->create(['name' => ExpenseCategory::LOAN_REPAYMENT, 'sort' => 2]);
            $this->konsumsi = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda', 'sort' => 3]);
            $this->lainnya = ExpenseCategory::factory()->create(['name' => 'Lainnya', 'sort' => 4]);
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function expense(string $date, ExpenseCategory $category, int $amount): void
    {
        $this->inTenant(fn () => CashTransaction::factory()->create(['date' => $date, 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => $amount, 'expense_category_id' => $category->id]));
    }

    /**
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function usage(string $from, string $to): array
    {
        return $this->inTenant(fn () => $this->app->make(FundUsageService::class)->between($from, $to));
    }

    // F17-05
    public function test_percentages_per_category_add_up_to_exactly_one_hundred(): void
    {
        $this->expense('2026-10-05', $this->fasum, 500000);
        $this->expense('2026-10-20', $this->fasum, 300000);
        $this->expense('2026-10-10', $this->konsumsi, 150000);
        $this->expense('2026-10-15', $this->lainnya, 50000);

        $usage = $this->usage('2026-10-01', '2026-10-31');

        $this->assertSame(1000000, $usage['total']);
        $this->assertSame([
            ['name' => 'Pembangunan fasum', 'amount' => 800000, 'percent' => 80, 'expenses' => 800000, 'loan_repayments' => 0],
            ['name' => 'Konsumsi ronda', 'amount' => 150000, 'percent' => 15, 'expenses' => 150000, 'loan_repayments' => 0],
            ['name' => 'Lainnya', 'amount' => 50000, 'percent' => 5, 'expenses' => 50000, 'loan_repayments' => 0],
        ], $usage['items']);

        // Pembagian yang tidak bulat tetap berjumlah tepat 100 (sisa terbesar).
        $this->assertSame([34, 33, 33], FundUsageService::percentages([1, 1, 1]));
        $this->assertSame([67, 27, 6], FundUsageService::percentages([200000, 80000, 20000]));
        $this->assertSame([100], FundUsageService::percentages([7]));
        $this->assertSame(100, array_sum(FundUsageService::percentages([333, 333, 333, 1])));
        $this->assertSame(100, array_sum(FundUsageService::percentages([1, 2, 3, 4, 5, 6, 7])));
    }

    // F17-06
    public function test_month_without_expenses_has_no_division_by_zero_and_renders_an_empty_state(): void
    {
        $this->assertSame(['total' => 0, 'items' => []], $this->usage('2026-10-01', '2026-10-31'));
        $this->assertSame([], FundUsageService::percentages([]));
        $this->assertSame([0, 0], FundUsageService::percentages([0, 0]));

        $this->get(self::USAGE.'?dari=2026-10&sampai=2026-10')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/FundUsage')
            ->where('report.total', 0)
            ->where('report.items', [])
            ->where('report.policy_notes', []));
    }

    // F17-07
    public function test_loan_repayment_counts_toward_the_purpose_category_of_its_loan(): void
    {
        $gapura = $this->inTenant(fn () => Loan::factory()->create(['purpose' => 'Pembangunan gapura', 'purpose_category_id' => $this->fasum->id, 'principal' => 1500000, 'borrowed_on' => '2026-10-01', 'disbursed_to_cash' => true]));
        $tanpaKategori = $this->inTenant(fn () => Loan::factory()->create(['lender_name' => 'Kas PKK', 'principal' => 300000, 'borrowed_on' => '2026-10-01']));
        $this->inTenant(function () use ($gapura): void {
            // Uang pinjaman masuk kas: bukan penggunaan dana.
            CashTransaction::factory()->create(['date' => '2026-10-01', 'direction' => CashDirection::In, 'kind' => CashKind::LoanDisbursement, 'amount' => 1500000, 'loan_id' => $gapura->id]);
        });
        $this->post("/griya-demo/bendahara/kas/pinjaman/{$gapura->id}/cicilan", ['amount' => 500000, 'date' => '2026-10-20', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post("/griya-demo/bendahara/kas/pinjaman/{$tanpaKategori->id}/cicilan", ['amount' => 100000, 'date' => '2026-10-21', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->expense('2026-10-10', $this->fasum, 300000);
        $this->expense('2026-10-12', $this->konsumsi, 100000);

        $usage = $this->usage('2026-10-01', '2026-10-31');

        $this->assertSame(1000000, $usage['total']);
        $this->assertSame([
            // Cicilan gapura 500.000 masuk fasum, bukan "Pengembalian pinjaman".
            ['name' => 'Pembangunan fasum', 'amount' => 800000, 'percent' => 80, 'expenses' => 300000, 'loan_repayments' => 500000],
            ['name' => 'Konsumsi ronda', 'amount' => 100000, 'percent' => 10, 'expenses' => 100000, 'loan_repayments' => 0],
            // Pinjaman tanpa kategori keperluan tetap terlihat (sama besar: kategori biasa lebih dulu).
            ['name' => 'Pengembalian pinjaman', 'amount' => 100000, 'percent' => 10, 'expenses' => 0, 'loan_repayments' => 100000],
        ], $usage['items']);

        // Pinjaman dan cicilannya tetap bukan pemasukan jimpitan warga.
        $this->assertSame(0, $this->inTenant(fn () => $this->app->make(CashService::class)->monthSummary('2026-10')->jimpitanIncome));
    }

    // F17-08
    public function test_recording_income_never_deducts_an_automatic_allocation(): void
    {
        $house = $this->inTenant(function (): House {
            DuesRate::factory()->for(DuesType::jimpitan(), 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $house = House::factory()->create(['block' => 'A', 'number' => '07']);
            Occupancy::factory()->for($house)->between('2026-10-01')->create();
            PolicyNote::query()->create(['body' => '±80% jimpitan untuk pembangunan fasum', 'effective_from' => '2026-10-01']);

            return $house;
        });

        $this->post('/griya-demo/bendahara/setoran/langsung', ['house_id' => $house->id, 'amount' => 100000, 'date' => '2026-12-01', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();

        // Hanya satu baris kas masuk sebesar setoran; tidak ada baris keluar atau alokasi apa pun.
        $rows = $this->inTenant(fn () => CashTransaction::query()->get());
        $this->assertCount(1, $rows);
        $this->assertSame(CashDirection::In, $rows[0]->direction);
        $this->assertSame(100000, $rows[0]->amount);
        $this->assertSame(100000, $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31')));
        $this->assertSame(100000, (int) $this->inTenant(fn () => Contribution::query()->sum('amount')));
        $this->assertSame(['total' => 0, 'items' => []], $this->usage('2026-10-01', '2026-12-31'));
    }

    // F17-03b
    public function test_policy_note_in_force_shows_on_the_usage_and_cash_reports(): void
    {
        $this->inTenant(function (): void {
            PolicyNote::query()->create(['body' => 'Kebijakan lama: 50% untuk fasum.', 'effective_from' => '2026-09-01']);
            PolicyNote::query()->create(['body' => 'Mulai November, ±80% jimpitan untuk pembangunan fasum sesuai rapat warga.', 'effective_from' => '2026-11-01']);
            PolicyNote::query()->create(['body' => 'Mulai 2027 dievaluasi ulang.', 'effective_from' => '2027-01-01']);
        });
        $this->expense('2026-10-10', $this->fasum, 100000);
        $this->expense('2026-11-10', $this->fasum, 200000);

        // Oktober: yang berlaku masih kebijakan lama.
        $this->get(self::USAGE.'?dari=2026-10&sampai=2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('report.policy_notes', [['body' => 'Kebijakan lama: 50% untuk fasum.', 'effective_from' => '2026-09-01', 'current' => true]]));

        // November: kebijakan baru; yang belum berlaku (2027) tidak ikut.
        $this->get(self::USAGE.'?dari=2026-11&sampai=2026-11')->assertInertia(fn (Assert $page) => $page
            ->has('report.policy_notes', 1)
            ->where('report.policy_notes.0.body', 'Mulai November, ±80% jimpitan untuk pembangunan fasum sesuai rapat warga.')
            ->where('report.policy_notes.0.current', true));

        // Rentang Okt–Nov: keduanya tampil, yang terbaru ditandai berlaku.
        $this->get(self::USAGE.'?dari=2026-10&sampai=2026-11')->assertInertia(fn (Assert $page) => $page
            ->has('report.policy_notes', 2)
            ->where('report.policy_notes.0.effective_from', '2026-11-01')
            ->where('report.policy_notes.0.current', true)
            ->where('report.policy_notes.1.effective_from', '2026-09-01')
            ->where('report.policy_notes.1.current', false));

        // Laporan kas bulanan ikut memuat catatan yang berlaku bulan itu.
        $this->get('/griya-demo/laporan/kas/2026-11')->assertInertia(fn (Assert $page) => $page
            ->has('report.policy_notes', 1)
            ->where('report.policy_notes.0.effective_from', '2026-11-01'));
        $this->get('/griya-demo/laporan/kas/2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('report.policy_notes.0.body', 'Kebijakan lama: 50% untuk fasum.'));
    }

    public function test_usage_report_covers_a_month_or_a_range_with_a_per_month_breakdown(): void
    {
        $this->expense('2026-10-10', $this->fasum, 100000);
        $this->expense('2026-11-10', $this->fasum, 200000);
        $this->expense('2026-11-12', $this->konsumsi, 100000);
        $this->inTenant(fn () => CashTransaction::factory()->create(['date' => '2026-11-05', 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => 60000]));

        $this->get(self::USAGE.'?dari=2026-10&sampai=2026-12')->assertInertia(fn (Assert $page) => $page
            ->where('report.from', '2026-10')
            ->where('report.to', '2026-12')
            // Desember masih berjalan: sampai hari ini.
            ->where('report.through', '2026-12-05')
            ->where('report.total', 400000)
            ->where('report.items.0.name', 'Pembangunan fasum')
            ->where('report.items.0.amount', 300000)
            ->where('report.items.0.percent', 75)
            ->where('report.items.1.percent', 25)
            ->where('report.months', [
                ['month' => '2026-10', 'total' => 100000, 'amounts' => [100000, 0]],
                ['month' => '2026-11', 'total' => 300000, 'amounts' => [200000, 100000]],
                ['month' => '2026-12', 'total' => 0, 'amounts' => [0, 0]],
            ])
            ->where('report.jimpitan_income', 60000)
            ->where('months', ['2026-12', '2026-11', '2026-10']));

        // Tanpa parameter: bulan berjalan. Rentang terbalik ditukar; bulan di luar pembukuan diabaikan.
        $this->get(self::USAGE)->assertInertia(fn (Assert $page) => $page->where('report.from', '2026-12')->where('report.to', '2026-12'));
        $this->get(self::USAGE.'?dari=2026-11&sampai=2026-10')->assertInertia(fn (Assert $page) => $page->where('report.from', '2026-10')->where('report.to', '2026-11'));
        $this->get(self::USAGE.'?dari=2026-01&sampai=ngawur')->assertInertia(fn (Assert $page) => $page->where('report.from', '2026-12')->where('report.to', '2026-12'));

        // Angka kotak "Penggunaan dana" di laporan kas dan tab Kas sama dengan rekap ini.
        $expected = [['name' => 'Pembangunan fasum', 'amount' => 200000, 'percent' => 67], ['name' => 'Konsumsi ronda', 'amount' => 100000, 'percent' => 33]];
        $this->get('/griya-demo/laporan/kas/2026-11')->assertInertia(fn (Assert $page) => $page->where('report.usage', $expected));
        $this->get('/griya-demo/bendahara/kas?bulan=2026-11')->assertInertia(fn (Assert $page) => $page->where('usage', $expected));
    }

    public function test_usage_report_is_for_treasurer_and_admin_only(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());
        $this->get(self::USAGE)->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get(self::USAGE)->assertRedirect('/griya-demo/login');
    }
}
