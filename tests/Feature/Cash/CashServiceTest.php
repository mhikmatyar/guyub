<?php

namespace Tests\Feature\Cash;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\Tenant;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashServiceTest extends TestCase
{
    use RefreshDatabase;

    private TenantContext $context;

    private CashService $service;

    private ExpenseCategory $fasum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->context = $this->app->make(TenantContext::class);
        $this->context->set(Tenant::factory()->create(['go_live_date' => '2026-11-01']));
        $this->service = $this->app->make(CashService::class);
        $this->fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
    }

    private function in(string $date, int $amount, CashKind $kind = CashKind::PatrolDeposit, array $attributes = []): CashTransaction
    {
        return CashTransaction::factory()->create([
            'date' => $date,
            'direction' => CashDirection::In,
            'kind' => $kind,
            'amount' => $amount,
            'description' => 'Masuk '.$kind->value,
            ...$attributes,
        ]);
    }

    private function out(string $date, int $amount, CashKind $kind = CashKind::Expense, array $attributes = []): CashTransaction
    {
        return CashTransaction::factory()->create([
            'date' => $date,
            'direction' => CashDirection::Out,
            'kind' => $kind,
            'amount' => $amount,
            'expense_category_id' => $this->fasum->id,
            'description' => 'Keluar '.$kind->value,
            ...$attributes,
        ]);
    }

    // F16-01
    public function test_cash_balance_is_money_in_minus_money_out_including_opening_balance(): void
    {
        $this->in('2026-11-01', 2000000, CashKind::OpeningBalance);
        $this->in('2026-11-05', 500000);
        $this->out('2026-11-10', 300000);

        $this->assertSame(2200000, $this->service->balanceAsOf('2026-11-30'));
        $this->assertSame(2500000, $this->service->balanceAsOf('2026-11-09'));
        $this->assertSame(2000000, $this->service->balanceAsOf('2026-11-01'));
        $this->assertSame(0, $this->service->balanceAsOf('2026-10-31'));
    }

    public function test_cash_balance_is_zero_without_transactions_and_can_go_negative(): void
    {
        $this->assertSame(0, $this->service->balanceAsOf('2026-11-30'));

        $this->out('2026-11-02', 75000);

        $this->assertSame(-75000, $this->service->balanceAsOf('2026-11-30'));
    }

    // F16-02
    public function test_ledger_has_running_balance_per_row(): void
    {
        $this->in('2026-11-01', 2000000, CashKind::OpeningBalance);
        $this->in('2026-11-02', 48500);
        $this->out('2026-11-03', 250000);
        $this->in('2026-11-03', 15000, CashKind::DirectDeposit);

        $ledger = $this->service->monthLedger('2026-11');

        $this->assertSame(0, $ledger->openingBalance);
        $this->assertSame([2000000, 2048500, 1798500, 1813500], array_map(fn ($entry) => $entry->balanceAfter, $ledger->entries));
        $this->assertSame([2000000, 48500, 0, 15000], array_map(fn ($entry) => $entry->in, $ledger->entries));
        $this->assertSame([0, 0, 250000, 0], array_map(fn ($entry) => $entry->out, $ledger->entries));
        $this->assertSame(2063500, $ledger->totalIn);
        $this->assertSame(250000, $ledger->totalOut);
        $this->assertSame(1813500, $ledger->closingBalance);
        $this->assertSame($this->fasum->id, $ledger->entries[2]->expenseCategoryId);
        $this->assertSame('2026-11-03', $ledger->toArray()['entries'][2]['date']);
    }

    // F16-02
    public function test_ledger_is_ordered_by_date_then_recorded_time(): void
    {
        // Dicatat belakangan tetapi bertanggal lebih awal → tampil lebih dulu.
        $lateDate = $this->in('2026-11-10', 1000, attributes: ['created_at' => '2026-11-10 20:00:00']);
        $earlyDate = $this->in('2026-11-05', 2000, attributes: ['created_at' => '2026-11-12 09:00:00']);

        // Tanggal sama: urut waktu catat, bukan urut id.
        $sameDayLater = $this->in('2026-11-20', 3000, attributes: ['created_at' => '2026-11-20 21:00:00']);
        $sameDayEarlier = $this->in('2026-11-20', 4000, attributes: ['created_at' => '2026-11-20 08:00:00']);

        $ledger = $this->service->monthLedger('2026-11');

        $this->assertSame(
            [$earlyDate->id, $lateDate->id, $sameDayEarlier->id, $sameDayLater->id],
            array_map(fn ($entry) => $entry->transactionId, $ledger->entries),
        );
        $this->assertSame([2000, 3000, 7000, 10000], array_map(fn ($entry) => $entry->balanceAfter, $ledger->entries));
    }

    public function test_opening_balance_of_a_month_is_the_closing_balance_of_the_previous_month(): void
    {
        $this->in('2026-10-15', 1000000, CashKind::OpeningBalance);
        $this->out('2026-10-20', 200000);
        $this->in('2026-11-02', 50000);
        $this->out('2026-12-01', 10000);

        $october = $this->service->monthLedger('2026-10');
        $november = $this->service->monthLedger('2026-11');
        $december = $this->service->monthLedger('2026-12');

        $this->assertSame(800000, $october->closingBalance);
        $this->assertSame($october->closingBalance, $november->openingBalance);
        $this->assertSame(850000, $november->closingBalance);
        $this->assertSame($november->closingBalance, $december->openingBalance);
        $this->assertSame($this->service->balanceAsOf('2026-12-31'), $december->closingBalance);
    }

    public function test_empty_month_keeps_the_balance_and_has_no_rows(): void
    {
        $this->in('2026-10-15', 1000000, CashKind::OpeningBalance);

        $ledger = $this->service->monthLedger('2026-11');

        $this->assertSame([], $ledger->entries);
        $this->assertSame(1000000, $ledger->openingBalance);
        $this->assertSame(1000000, $ledger->closingBalance);
        $this->assertSame(0, $ledger->totalIn);
    }

    public function test_ledger_only_contains_rows_inside_the_range(): void
    {
        $this->in('2026-10-31', 1000);
        $inside = $this->in('2026-11-01', 2000);
        $last = $this->in('2026-11-30', 3000);
        $this->in('2026-12-01', 4000);

        $ledger = $this->service->monthLedger('2026-11');

        $this->assertSame([$inside->id, $last->id], array_map(fn ($entry) => $entry->transactionId, $ledger->entries));
        $this->assertSame(1000, $ledger->openingBalance);
        $this->assertSame(6000, $ledger->closingBalance);
    }

    // F20-01
    public function test_loans_are_not_counted_as_resident_income_or_as_expenses(): void
    {
        $loan = Loan::factory()->create(['disbursed_to_cash' => true, 'principal' => 1000000]);

        $this->in('2026-11-01', 2000000, CashKind::OpeningBalance);
        $this->in('2026-11-02', 48500, CashKind::PatrolDeposit);
        $this->in('2026-11-03', 15000, CashKind::DirectDeposit);
        $this->in('2026-11-04', 1000000, CashKind::LoanDisbursement, ['loan_id' => $loan->id]);
        $this->out('2026-11-10', 250000, CashKind::Expense);
        $this->out('2026-11-15', 500000, CashKind::LoanRepayment, ['loan_id' => $loan->id]);

        $summary = $this->service->monthSummary('2026-11');

        $this->assertSame(63500, $summary->jimpitanIncome);
        $this->assertSame(48500, $summary->in(CashKind::PatrolDeposit));
        $this->assertSame(15000, $summary->in(CashKind::DirectDeposit));
        $this->assertSame(1000000, $summary->in(CashKind::LoanDisbursement));
        $this->assertSame(2000000, $summary->in(CashKind::OpeningBalance));
        $this->assertSame(250000, $summary->out(CashKind::Expense));
        $this->assertSame(500000, $summary->out(CashKind::LoanRepayment));

        // Semua tetap masuk hitungan saldo kas.
        $this->assertSame(3063500, $summary->totalIn);
        $this->assertSame(750000, $summary->totalOut);
        $this->assertSame(2313500, $summary->closingBalance);
        $this->assertSame($this->service->balanceAsOf('2026-11-30'), $summary->closingBalance);
        $this->assertSame(63500, $summary->toArray()['jimpitan_income']);
    }

    public function test_corrections_are_reported_separately_in_both_directions(): void
    {
        $this->in('2026-11-02', 48500);
        $this->in('2026-11-05', 500, CashKind::Correction);
        $this->out('2026-11-06', 200, CashKind::Correction, ['expense_category_id' => null]);

        $summary = $this->service->monthSummary('2026-11');

        $this->assertSame(48500, $summary->jimpitanIncome);
        $this->assertSame(500, $summary->in(CashKind::Correction));
        $this->assertSame(200, $summary->out(CashKind::Correction));
        $this->assertSame(48800, $summary->closingBalance);
    }

    public function test_summary_and_ledger_agree(): void
    {
        $this->in('2026-10-20', 900000, CashKind::OpeningBalance);
        $this->in('2026-11-02', 48500);
        $this->out('2026-11-10', 250000);

        $ledger = $this->service->monthLedger('2026-11');
        $summary = $this->service->monthSummary('2026-11');

        $this->assertSame($ledger->openingBalance, $summary->openingBalance);
        $this->assertSame($ledger->totalIn, $summary->totalIn);
        $this->assertSame($ledger->totalOut, $summary->totalOut);
        $this->assertSame($ledger->closingBalance, $summary->closingBalance);
    }

    public function test_cash_of_another_tenant_is_never_included(): void
    {
        $this->in('2026-11-02', 48500);

        $this->context->run(Tenant::factory()->create(), function (): void {
            CashTransaction::factory()->create(['date' => '2026-11-02', 'amount' => 9000000]);

            $this->assertSame(9000000, $this->app->make(CashService::class)->balanceAsOf('2026-11-30'));
        });

        $this->assertSame(48500, $this->service->balanceAsOf('2026-11-30'));
        $this->assertCount(1, $this->service->monthLedger('2026-11')->entries);
    }
}
