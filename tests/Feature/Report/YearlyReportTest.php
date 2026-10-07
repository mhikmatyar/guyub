<?php

namespace Tests\Feature\Report;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class YearlyReportTest extends TestCase
{
    use RefreshDatabase;

    private const YEARLY = '/griya-demo/laporan/tahunan';

    private Tenant $tenant;

    private TenantContext $context;

    private DuesType $jimpitan;

    /** @var array<string, Occupancy> */
    private array $occupancies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 10 Januari 2027; mulai pakai 1 Oktober 2026; tarif Rp 500.
        $this->travelTo(now()->parse('2027-01-10 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
            $konsumsi = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);

            // A-07 Bu Rina: sejak 1 Okt. Okt 31 hari (15.500), Nov 30 hari (15.000), Des 31 hari (15.500).
            $this->occupy('A', '07', 'Bu Rina', '2026-10-01');
            $this->pay('Bu Rina', '2026-10-05', 20000);
            $this->pay('Bu Rina', '2026-11-10', 10000);
            $this->pay('Bu Rina', '2027-01-05', 7000);
            // B-01 Pak Baru: masuk 16 Nov (Nov 15 hari = 7.500; Des 15.500).
            $this->occupy('B', '01', 'Pak Baru', '2026-11-16');
            $this->pay('Pak Baru', '2026-12-01', 30000);
            // B-02 Bu Pindah: 1 Okt – 31 Okt saja.
            $this->occupy('B', '02', 'Bu Pindah', '2026-10-01', '2026-10-31');
            $this->pay('Bu Pindah', '2026-10-02', 15500);

            // Kas 2026.
            $this->cash('2026-10-01', CashKind::OpeningBalance, 1000000);
            $this->cash('2026-10-05', CashKind::PatrolDeposit, 35500);
            $this->cash('2026-11-10', CashKind::PatrolDeposit, 10000);
            $this->cash('2026-12-01', CashKind::DirectDeposit, 30000);
            $this->cash('2026-10-20', CashKind::Expense, 60000, CashDirection::Out, ['expense_category_id' => $fasum->id]);
            $this->cash('2026-11-20', CashKind::Expense, 20000, CashDirection::Out, ['expense_category_id' => $fasum->id]);
            $this->cash('2026-12-20', CashKind::Expense, 20000, CashDirection::Out, ['expense_category_id' => $konsumsi->id]);
            $loan = Loan::factory()->create(['principal' => 500000, 'borrowed_on' => '2026-11-01', 'disbursed_to_cash' => true]);
            $this->cash('2026-11-01', CashKind::LoanDisbursement, 500000, extra: ['loan_id' => $loan->id]);
            $this->cash('2026-12-15', CashKind::LoanRepayment, 200000, CashDirection::Out, ['loan_id' => $loan->id]);
            // Kas 2027.
            $this->cash('2027-01-05', CashKind::PatrolDeposit, 7000);

            BookClosing::factory()->create(['month' => '2026-10']);
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function occupy(string $block, string $number, string $name, string $from, ?string $to = null): void
    {
        $this->occupancies[$name] = Occupancy::factory()->for(House::factory()->create(['block' => $block, 'number' => $number]))->between($from, $to)->create(['resident_name' => $name]);
    }

    private function pay(string $name, string $date, int $amount): void
    {
        Contribution::factory()->forOccupancy($this->occupancies[$name])->for($this->jimpitan, 'duesType')->create(['date' => $date, 'amount' => $amount]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function cash(string $date, CashKind $kind, int $amount, CashDirection $direction = CashDirection::In, array $extra = []): void
    {
        CashTransaction::factory()->create(['date' => $date, 'direction' => $direction, 'kind' => $kind, 'amount' => $amount, ...$extra]);
    }

    // F09-11
    public function test_yearly_matrix_shows_twelve_months_per_resident_with_year_totals(): void
    {
        $this->get(self::YEARLY.'/2026')->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Yearly')
            ->where('report.year', 2026)
            ->where('report.through', '2026-12-31')
            ->has('report.months', 12)
            ->where('report.months.0', '2026-01')
            ->where('report.months.11', '2026-12')
            ->where('report.blocks', ['A', 'B'])
            ->has('report.rows', 3)
            // Bu Rina: Jan–Sep kosong (sebelum mulai pakai), lalu Okt, Nov, Des.
            ->where('report.rows.0.house', 'A-07')
            ->where('report.rows.0.resident', 'Bu Rina')
            ->has('report.rows.0.months', 12)
            ->where('report.rows.0.months.0', null)
            ->where('report.rows.0.months.8', null)
            ->where('report.rows.0.months.9', ['contributed' => 20000, 'closing_balance' => 4500])
            ->where('report.rows.0.months.10', ['contributed' => 10000, 'closing_balance' => -500])
            ->where('report.rows.0.months.11', ['contributed' => 0, 'closing_balance' => -16000])
            ->where('report.rows.0.contributed', 30000)
            ->where('report.rows.0.obligation', 46000)
            ->where('report.rows.0.closing_balance', -16000)
            // Pak Baru: mulai November.
            ->where('report.rows.1.resident', 'Pak Baru')
            ->where('report.rows.1.months.9', null)
            ->where('report.rows.1.months.10', ['contributed' => 0, 'closing_balance' => -7500])
            ->where('report.rows.1.months.11', ['contributed' => 30000, 'closing_balance' => 7000])
            ->where('report.rows.1.closing_balance', 7000)
            // Bu Pindah: hanya Oktober; saldo akhir tahun = saldo saat keluar.
            ->where('report.rows.2.resident', 'Bu Pindah')
            ->where('report.rows.2.months.9', ['contributed' => 15500, 'closing_balance' => 0])
            ->where('report.rows.2.months.10', null)
            ->where('report.rows.2.closing_balance', 0)
            // Total per bulan dan total tahun.
            ->where('report.totals.months.9', ['contributed' => 35500, 'closing_balance' => 4500])
            ->where('report.totals.months.11', ['contributed' => 30000, 'closing_balance' => -9000])
            ->where('report.totals.contributed', 75500)
            ->where('report.totals.obligation', 46000 + 23000 + 15500)
            ->where('report.totals.closing_balance', -9000)
            ->where('years', [2027, 2026])
            ->where('tabMonth', '2026-12'));

        // Sama dengan BalanceService per akhir tahun.
        $service = $this->app->make(BalanceService::class);
        $this->assertSame(-16000, $this->inTenant(fn () => $service->balance($this->occupancies['Bu Rina'], '2026-12-31')->balance));
        $this->assertSame(7000, $this->inTenant(fn () => $service->balance($this->occupancies['Pak Baru'], '2026-12-31')->balance));
    }

    // F09-12
    public function test_yearly_cash_report_shows_opening_income_by_source_expenses_by_category_and_closing(): void
    {
        $this->get(self::YEARLY.'/2026')->assertInertia(fn (Assert $page) => $page
            ->where('report.cash.opening', 0)
            ->where('report.cash.opening_entries', 1000000)
            ->where('report.cash.patrol_deposits', 45500)
            ->where('report.cash.direct_deposits', 30000)
            ->where('report.cash.loan_disbursements', 500000)
            ->where('report.cash.total_in', 1575500)
            // Pinjaman tanpa kategori keperluan: cicilannya tampil sebagai "Pengembalian pinjaman". Total tepat 100%.
            ->where('report.cash.expenses', [
                ['name' => 'Pengembalian pinjaman', 'amount' => 200000, 'percent' => 67],
                ['name' => 'Pembangunan fasum', 'amount' => 80000, 'percent' => 27],
                ['name' => 'Konsumsi ronda', 'amount' => 20000, 'percent' => 6],
            ])
            ->where('report.cash.loan_repayments', 200000)
            ->where('report.cash.total_out', 300000)
            ->where('report.cash.closing', 1275500)
            ->where('report.cash.loans.0.outstanding', 300000)
            // Ringkasan tiap bulan; sebelum mulai pakai kosong.
            ->has('report.cash.months', 12)
            ->where('report.cash.months.8', ['month' => '2026-09', 'opening' => null, 'in' => null, 'out' => null, 'closing' => null, 'closed' => false])
            ->where('report.cash.months.9', ['month' => '2026-10', 'opening' => 0, 'in' => 1035500, 'out' => 60000, 'closing' => 975500, 'closed' => true])
            ->where('report.cash.months.10', ['month' => '2026-11', 'opening' => 975500, 'in' => 510000, 'out' => 20000, 'closing' => 1465500, 'closed' => false])
            ->where('report.cash.months.11.closing', 1275500));

        $this->assertSame(1275500, $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31')));
    }

    public function test_running_year_is_counted_up_to_today_and_continues_from_last_year(): void
    {
        $this->get(self::YEARLY.'/2027')->assertInertia(fn (Assert $page) => $page
            ->where('report.through', '2027-01-10')
            // Saldo awal tahun = saldo akhir tahun lalu.
            ->where('report.cash.opening', 1275500)
            ->where('report.cash.patrol_deposits', 7000)
            ->where('report.cash.closing', 1282500)
            ->where('report.cash.months.0.opening', 1275500)
            ->where('report.cash.months.1.closing', null)
            // Bu Pindah sudah keluar tahun lalu: tidak ikut.
            ->has('report.rows', 2)
            // Januari sampai tanggal 10: kewajiban 5.000.
            ->where('report.rows.0.months.0', ['contributed' => 7000, 'closing_balance' => -14000])
            ->where('report.rows.0.months.1', null)
            ->where('report.rows.0.obligation', 5000)
            ->where('tabMonth', '2027-01'));
    }

    public function test_block_filter_and_unknown_years(): void
    {
        $this->get(self::YEARLY.'/2026?blok=B')->assertInertia(fn (Assert $page) => $page
            ->where('report.block', 'B')
            ->has('report.rows', 2)
            ->where('report.totals.contributed', 45500)
            // Kas tidak ikut terfilter blok.
            ->where('report.cash.closing', 1275500));

        $this->get(self::YEARLY.'/2026?blok=Z')->assertInertia(fn (Assert $page) => $page->where('report.block', null)->has('report.rows', 3));

        foreach (['2025', '2028', '26', 'tahun'] as $year) {
            $this->get(self::YEARLY.'/'.$year)->assertNotFound();
        }
    }

    public function test_yearly_report_is_for_treasurer_and_admin_only(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());
        $this->get(self::YEARLY.'/2026')->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get(self::YEARLY.'/2026')->assertRedirect('/griya-demo/login');
    }
}
