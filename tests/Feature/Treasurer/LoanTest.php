<?php

namespace Tests\Feature\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\LoanStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CashService;
use App\Services\LoanService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoanTest extends TestCase
{
    use RefreshDatabase;

    private const LOANS = '/griya-demo/bendahara/kas/pinjaman';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private ExpenseCategory $fasum;

    private ExpenseCategory $loanRepayment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-13 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-09-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $this->inTenant(function (): void {
            $this->fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum', 'sort' => 1]);
            $this->loanRepayment = ExpenseCategory::factory()->create(['name' => ExpenseCategory::LOAN_REPAYMENT, 'sort' => 2]);
            CashTransaction::factory()->create(['date' => '2026-09-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 3000000, 'description' => 'Saldo awal']);
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function borrow(array $overrides = []): TestResponse
    {
        return $this->from(self::LOANS.'/baru')->post(self::LOANS, [
            'lender_name' => 'Kas RT',
            'purpose' => 'Pembangunan gapura',
            'purpose_category_id' => $this->fasum->id,
            'principal' => 1000000,
            'borrowed_on' => '2026-10-10',
            'disbursed_to_cash' => true,
            'note' => 'Hasil rapat warga',
            'client_uuid' => (string) Str::uuid(),
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function repay(Loan $loan, array $overrides = []): TestResponse
    {
        return $this->from(self::LOANS)->post(self::LOANS."/{$loan->id}/cicilan", [
            'amount' => 500000,
            'date' => '2026-10-12',
            'client_uuid' => (string) Str::uuid(),
            ...$overrides,
        ]);
    }

    /** Pinjaman berjalan Rp 1.500.000 yang tidak masuk kas (seperti data saldo awal). */
    private function runningLoan(int $principal = 1500000): Loan
    {
        return $this->inTenant(fn () => Loan::factory()->create(['principal' => $principal, 'borrowed_on' => '2026-09-01', 'purpose_category_id' => $this->fasum->id]));
    }

    private function cashBalance(): int
    {
        return $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31'));
    }

    private function outstanding(Loan $loan): int
    {
        return $this->inTenant(fn () => $this->app->make(LoanService::class)->outstanding($loan));
    }

    // F20-02
    public function test_loan_paid_into_the_cash_adds_a_disbursement_entry_and_the_debt(): void
    {
        $this->borrow()->assertRedirect(self::LOANS)->assertSessionHas('status', 'Pinjaman dari Kas RT tercatat dan masuk kas.');

        $loan = $this->inTenant(fn () => Loan::query()->sole());
        $this->assertSame('Kas RT', $loan->lender_name);
        $this->assertSame('Pembangunan gapura', $loan->purpose);
        $this->assertSame($this->fasum->id, $loan->purpose_category_id);
        $this->assertSame(1000000, $loan->principal);
        $this->assertSame('2026-10-10', $loan->borrowed_on->toDateString());
        $this->assertTrue($loan->disbursed_to_cash);
        $this->assertSame(LoanStatus::Active, $loan->status);
        $this->assertSame('Hasil rapat warga', $loan->note);
        $this->assertSame(1000000, $this->outstanding($loan));

        $cash = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::LoanDisbursement)->sole());
        $this->assertSame(CashDirection::In, $cash->direction);
        $this->assertSame(1000000, $cash->amount);
        $this->assertSame('2026-10-10', $cash->date->toDateString());
        $this->assertSame($loan->id, $cash->loan_id);
        $this->assertSame('Pinjaman dari Kas RT · Pembangunan gapura', $cash->description);
        $this->assertSame($this->treasurer->id, $cash->recorded_by);
        $this->assertSame(4000000, $this->cashBalance());

        // Pinjaman bukan pemasukan jimpitan warga.
        $summary = $this->inTenant(fn () => $this->app->make(CashService::class)->monthSummary('2026-10'));
        $this->assertSame(0, $summary->jimpitanIncome);
    }

    // F20-03
    public function test_loan_paid_directly_by_the_other_fund_only_records_the_debt(): void
    {
        $this->borrow(['disbursed_to_cash' => false, 'purpose_category_id' => null, 'note' => null])
            ->assertRedirect(self::LOANS)
            ->assertSessionHas('status', 'Pinjaman dari Kas RT tercatat sebagai utang (tidak masuk kas).');

        $loan = $this->inTenant(fn () => Loan::query()->sole());
        $this->assertFalse($loan->disbursed_to_cash);
        $this->assertNull($loan->purpose_category_id);
        $this->assertNull($loan->note);
        $this->assertSame(1000000, $this->outstanding($loan));
        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame(3000000, $this->cashBalance());
    }

    // F20-04
    public function test_required_fields_and_invalid_amounts_are_rejected(): void
    {
        foreach ([null, '', '   '] as $blank) {
            $this->borrow(['lender_name' => $blank])->assertSessionHasErrors('lender_name');
            $this->borrow(['purpose' => $blank])->assertSessionHasErrors('purpose');
        }

        foreach ([null, '', 0, -1000, 1000.5, '1.000.000', 1000000001] as $principal) {
            $this->borrow(['principal' => $principal])->assertSessionHasErrors('principal');
        }

        foreach ([null, '', '10/10/2026', '2026-10-14'] as $date) {
            $this->borrow(['borrowed_on' => $date])->assertSessionHasErrors('borrowed_on');
            $this->borrow(['borrowed_on' => $date, 'disbursed_to_cash' => false])->assertSessionHasErrors('borrowed_on');
        }

        $this->borrow(['disbursed_to_cash' => null])->assertSessionHasErrors('disbursed_to_cash');
        $this->borrow(['client_uuid' => 'bukan-uuid'])->assertSessionHasErrors('client_uuid');
        $this->borrow(['purpose_category_id' => $this->loanRepayment->id])->assertSessionHasErrors('purpose_category_id');
        $this->borrow(['purpose_category_id' => 999999])->assertSessionHasErrors('purpose_category_id');

        $this->assertSame(0, $this->inTenant(fn () => Loan::query()->count()));
        $this->assertSame(3000000, $this->cashBalance());
    }

    public function test_money_entering_the_cash_follows_the_ledger_date_rules_but_a_bare_debt_may_be_older(): void
    {
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-09', 'closed_by' => $this->treasurer->id]));

        // Masuk kas: bulan tertutup dan sebelum mulai pakai ditolak.
        $this->borrow(['borrowed_on' => '2026-09-15'])->assertSessionHasErrors('borrowed_on');
        $this->borrow(['borrowed_on' => '2026-08-15'])->assertSessionHasErrors('borrowed_on');
        $this->assertSame(0, $this->inTenant(fn () => Loan::query()->count()));

        // Hanya utang: tanggal lampau diterima.
        $this->borrow(['borrowed_on' => '2026-08-15', 'disbursed_to_cash' => false])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inTenant(fn () => Loan::query()->count()));
    }

    public function test_double_submit_creates_only_one_loan(): void
    {
        $uuid = (string) Str::uuid();

        $this->borrow(['client_uuid' => $uuid])->assertRedirect(self::LOANS);
        $this->borrow(['client_uuid' => $uuid])->assertRedirect(self::LOANS)->assertSessionHasNoErrors();

        $this->assertSame(1, $this->inTenant(fn () => Loan::query()->count()));
        $this->assertSame(4000000, $this->cashBalance());
    }

    // F20-05
    public function test_installment_is_a_cash_out_linked_to_the_loan_and_lowers_the_debt(): void
    {
        $loan = $this->runningLoan();

        $this->repay($loan, ['note' => 'Cicilan pertama'])->assertRedirect(self::LOANS)->assertSessionHas('status', 'Cicilan tercatat. Sisa pinjaman Rp 1.000.000.');

        $repayment = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::LoanRepayment)->sole());
        $this->assertSame(CashDirection::Out, $repayment->direction);
        $this->assertSame(500000, $repayment->amount);
        $this->assertSame('2026-10-12', $repayment->date->toDateString());
        $this->assertSame($loan->id, $repayment->loan_id);
        $this->assertSame($this->loanRepayment->id, $repayment->expense_category_id);
        $this->assertSame('Cicilan pinjaman Kas Bapak-bapak · Pembangunan gapura · Cicilan pertama', $repayment->description);
        $this->assertSame($this->treasurer->id, $repayment->recorded_by);

        $this->assertSame(1000000, $this->outstanding($loan));
        $this->assertSame(LoanStatus::Active, $this->inTenant(fn () => $loan->fresh())->status);
        $this->assertSame(2500000, $this->cashBalance());
    }

    // F20-06
    public function test_paying_the_rest_marks_the_loan_as_paid(): void
    {
        $loan = $this->runningLoan();

        $this->repay($loan);
        $this->repay($loan, ['amount' => 1000000])->assertSessionHas('status', 'Pinjaman dari Kas Bapak-bapak lunas.');

        $this->assertSame(0, $this->outstanding($loan));
        $this->assertSame(LoanStatus::Paid, $this->inTenant(fn () => $loan->fresh())->status);
        $this->assertSame(1500000, $this->cashBalance());

        // Pinjaman yang sudah lunas tidak bisa dicicil lagi.
        $this->repay($loan, ['amount' => 1])->assertSessionHasErrors('amount');
        $this->assertSame(2, $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::LoanRepayment)->count()));
    }

    // F20-07
    public function test_paying_more_than_the_remaining_debt_is_rejected(): void
    {
        $loan = $this->runningLoan(1000000);

        $this->repay($loan, ['amount' => 2000000])->assertSessionHasErrors('amount');
        $this->repay($loan, ['amount' => 1000001])->assertSessionHasErrors('amount');

        foreach ([null, '', 0, -500, 500.5, '500.000'] as $amount) {
            $this->repay($loan, ['amount' => $amount])->assertSessionHasErrors('amount');
        }

        $this->assertSame(1000000, $this->outstanding($loan));
        $this->assertSame(3000000, $this->cashBalance());
        $this->assertSame(LoanStatus::Active, $this->inTenant(fn () => $loan->fresh())->status);
    }

    public function test_installment_date_must_be_open_and_not_before_the_loan(): void
    {
        $loan = $this->inTenant(fn () => Loan::factory()->create(['borrowed_on' => '2026-10-05']));
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-09', 'closed_by' => $this->treasurer->id]));

        foreach (['2026-10-14', '2026-10-04', '2026-09-30', '2026-08-01', '12/10/2026', null] as $date) {
            $this->repay($loan, ['date' => $date])->assertSessionHasErrors('date');
        }

        $this->assertSame(1500000, $this->outstanding($loan));

        $this->repay($loan, ['date' => '2026-10-05'])->assertSessionHasNoErrors();
        $this->assertSame(1000000, $this->outstanding($loan));
    }

    // F20-08
    public function test_double_submit_creates_only_one_installment(): void
    {
        $loan = $this->runningLoan();
        $uuid = (string) Str::uuid();

        $this->repay($loan, ['client_uuid' => $uuid])->assertSessionHasNoErrors();
        $this->repay($loan, ['client_uuid' => $uuid])->assertSessionHasNoErrors()->assertRedirect(self::LOANS);

        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::LoanRepayment)->count()));
        $this->assertSame(1000000, $this->outstanding($loan));
        $this->assertSame(2500000, $this->cashBalance());
    }

    // F20-09 (beranda bendahara & tab Kas; bagian laporan menyusul di F20-09b)
    public function test_remaining_debt_shows_consistently_on_home_cash_tab_and_loan_page(): void
    {
        $loan = $this->runningLoan();
        $this->repay($loan);
        $paid = $this->inTenant(fn () => Loan::factory()->create(['lender_name' => 'Kas PKK', 'principal' => 200000, 'borrowed_on' => '2026-10-01']));
        $this->repay($paid, ['amount' => 200000]);

        $expected = [['id' => $loan->id, 'lender' => 'Kas Bapak-bapak', 'purpose' => 'Pembangunan gapura', 'principal' => 1500000, 'outstanding' => 1000000]];

        $this->get('/griya-demo/bendahara')->assertInertia(fn (Assert $page) => $page->where('overview.loans', $expected));
        $this->get('/griya-demo/bendahara/kas')->assertInertia(fn (Assert $page) => $page->where('loans', $expected));

        $this->get(self::LOANS)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Loans/Index')
            ->where('totalOutstanding', 1000000)
            ->where('today', '2026-10-13')
            ->has('loans', 2)
            // Yang masih berjalan di atas, yang lunas di bawah.
            ->where('loans.0.id', $loan->id)
            ->where('loans.0.outstanding', 1000000)
            ->where('loans.0.status', 'active')
            ->where('loans.0.category', 'Pembangunan fasum')
            ->where('loans.0.disbursed_to_cash', false)
            ->has('loans.0.repayments', 1)
            ->where('loans.0.repayments.0.amount', 500000)
            ->where('loans.1.id', $paid->id)
            ->where('loans.1.outstanding', 0)
            ->where('loans.1.status', 'paid'));

        // Di rekap penggunaan dana, cicilan dihitung ke kategori keperluan pinjamannya (gapura = fasum);
        // pinjaman tanpa kategori keperluan tampil sebagai "Pengembalian pinjaman".
        $this->get('/griya-demo/bendahara/kas')->assertInertia(fn (Assert $page) => $page
            ->where('summary.out', 700000)
            ->where('usage', [
                ['name' => 'Pembangunan fasum', 'amount' => 500000, 'percent' => 71],
                ['name' => 'Pengembalian pinjaman', 'amount' => 200000, 'percent' => 29],
            ]));
    }

    public function test_create_form_offers_purpose_categories_without_loan_repayment(): void
    {
        $this->inTenant(fn () => ExpenseCategory::factory()->create(['name' => 'Kategori lama', 'is_active' => false]));

        $this->get(self::LOANS.'/baru')->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Loans/Create')
            ->where('today', '2026-10-13')
            ->where('categories', [['id' => $this->fasum->id, 'name' => 'Pembangunan fasum']]));
    }

    public function test_only_treasurers_of_this_tenant_can_manage_loans(): void
    {
        $loan = $this->runningLoan();
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => Loan::factory()->create());

        $this->repay($foreign)->assertNotFound();

        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());

        $this->get(self::LOANS)->assertForbidden();
        $this->get(self::LOANS.'/baru')->assertForbidden();
        $this->borrow()->assertForbidden();
        $this->repay($loan)->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get(self::LOANS)->assertRedirect('/griya-demo/login');
        $this->borrow()->assertRedirect('/griya-demo/login');
        $this->repay($loan)->assertRedirect('/griya-demo/login');

        $this->assertSame(1, $this->inTenant(fn () => Loan::query()->count()));
        $this->assertSame(1500000, $this->outstanding($loan));
    }
}
