<?php

namespace Tests\Feature\Schema;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\LoanStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\PatrolSession;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CashSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->context = $this->app->make(TenantContext::class);
        $this->context->set($this->tenant);
    }

    // DB-09
    public function test_a_month_can_only_be_closed_once_per_tenant(): void
    {
        BookClosing::factory()->create(['month' => '2026-11']);

        $this->expectException(QueryException::class);

        BookClosing::factory()->create(['month' => '2026-11']);
    }

    // DB-09
    public function test_other_months_and_other_tenants_can_be_closed(): void
    {
        BookClosing::factory()->create(['month' => '2026-11']);
        BookClosing::factory()->create(['month' => '2026-12']);

        $this->context->run(
            Tenant::factory()->create(),
            fn () => BookClosing::factory()->create(['month' => '2026-11']),
        );

        $this->assertSame(2, BookClosing::query()->count());
    }

    public function test_book_closing_keeps_snapshot_and_revision_flag(): void
    {
        $closing = BookClosing::factory()->create(['snapshot' => ['cash' => ['closing_balance' => 2200000]]])->fresh();

        $this->assertSame(2200000, $closing->snapshot['cash']['closing_balance']);
        $this->assertFalse($closing->isRevised());

        $closing->update(['revised_at' => now()]);

        $this->assertTrue($closing->fresh()->isRevised());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'nol' => [0],
            'negatif' => [-5000],
        ];
    }

    // DB-10
    #[DataProvider('invalidAmounts')]
    public function test_cash_amount_must_be_positive(int $amount): void
    {
        $this->expectException(QueryException::class);

        CashTransaction::factory()->create(['amount' => $amount]);
    }

    public function test_cash_transaction_stores_direction_kind_and_links(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);

        $opening = CashTransaction::factory()->openingBalance(2000000)->create()->fresh();
        $expense = CashTransaction::factory()->expense($category)->create(['amount' => 250000])->fresh();

        $this->assertSame(CashDirection::In, $opening->direction);
        $this->assertSame(CashKind::OpeningBalance, $opening->kind);
        $this->assertSame(2000000, $opening->amount);
        $this->assertSame(CashDirection::Out, $expense->direction);
        $this->assertTrue($expense->expenseCategory->is($category));
        $this->assertSame($this->tenant->id, $expense->tenant_id);
    }

    public function test_patrol_session_links_to_its_cash_transaction(): void
    {
        $session = PatrolSession::factory()->create();
        $deposit = CashTransaction::factory()->create([
            'kind' => CashKind::PatrolDeposit,
            'amount' => 48500,
            'patrol_session_id' => $session->id,
        ]);

        $session->update(['cash_transaction_id' => $deposit->id]);

        $this->assertTrue($deposit->patrolSession->is($session));

        $this->expectException(QueryException::class);

        $session->update(['cash_transaction_id' => 999999]);
    }

    public function test_expense_category_name_is_unique_per_tenant(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);

        $this->context->run(
            Tenant::factory()->create(),
            fn () => ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']),
        );

        $this->expectException(QueryException::class);

        ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);
    }

    public function test_category_in_use_cannot_be_deleted(): void
    {
        $category = ExpenseCategory::factory()->create();
        CashTransaction::factory()->expense($category)->create();

        $this->expectException(QueryException::class);

        $category->delete();
    }

    public function test_loan_defaults_and_repayments(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
        $repaymentCategory = ExpenseCategory::factory()->create(['name' => 'Pengembalian pinjaman']);
        $loan = Loan::factory()->create(['purpose_category_id' => $category->id])->fresh();

        CashTransaction::factory()->expense($repaymentCategory)->create([
            'kind' => CashKind::LoanRepayment,
            'loan_id' => $loan->id,
            'amount' => 500000,
        ]);
        CashTransaction::factory()->create(['amount' => 100000]);

        $this->assertSame(LoanStatus::Active, $loan->status);
        $this->assertFalse($loan->disbursed_to_cash);
        $this->assertSame(1500000, $loan->principal);
        $this->assertTrue($loan->purposeCategory->is($category));
        $this->assertSame(1, $loan->repayments()->count());
        $this->assertSame(500000, (int) $loan->repayments()->sum('amount'));
    }

    public function test_policy_notes_keep_history(): void
    {
        PolicyNote::factory()->create(['effective_from' => '2026-10-01']);
        PolicyNote::factory()->create(['body' => 'Mulai Jan 2027, 70% untuk fasum.', 'effective_from' => '2027-01-01']);

        $latest = PolicyNote::query()->orderByDesc('effective_from')->first();

        $this->assertSame(2, PolicyNote::query()->count());
        $this->assertSame('2027-01-01', $latest->effective_from->toDateString());
    }
}
