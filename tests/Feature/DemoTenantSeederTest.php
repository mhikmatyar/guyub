<?php

namespace Tests\Feature;

use App\Enums\BalanceStatus;
use App\Enums\CashKind;
use App\Enums\LoanStatus;
use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DemoTenantSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedDemo(): Tenant
    {
        $this->seed(DemoTenantSeeder::class);

        $tenant = Tenant::query()->where('slug', 'griya-demo')->sole();
        $this->app->make(TenantContext::class)->set($tenant);

        return $tenant;
    }

    // DB-12
    public function test_it_creates_the_demo_housing_estate(): void
    {
        $tenant = $this->seedDemo();

        $this->assertSame('2026-09-01', $tenant->go_live_date->toDateString());
        $this->assertSame(100, House::query()->count());
        $this->assertSame(7, PatrolGroup::query()->count());
        $this->assertSame([0, 1, 2, 3, 4, 5, 6], PatrolGroup::query()->orderBy('weekday')->pluck('weekday')->all());
        $this->assertSame(56, PatrolMember::query()->count());
        $this->assertSame(ExpenseCategory::DEFAULTS, ExpenseCategory::query()->orderBy('sort')->pluck('name')->all());
        $this->assertSame(500, $this->app->make(BalanceService::class)->rateOn('2026-09-15'));

        $loan = Loan::query()->sole();

        $this->assertSame('Kas Bapak-bapak', $loan->lender_name);
        $this->assertSame(1500000, $loan->principal);
        $this->assertSame(LoanStatus::Active, $loan->status);
        $this->assertFalse($loan->disbursed_to_cash);
        $this->assertSame(0, $loan->repayments()->count());
    }

    // DB-12
    public function test_it_creates_demo_accounts_with_hashed_pins(): void
    {
        $this->seedDemo();

        $admin = User::query()->where('phone', '081200000001')->sole();
        $treasurer = User::query()->where('phone', '081200000002')->sole();
        $pin = (string) config('guyub.demo.pin');

        $this->assertTrue($admin->hasRole(Role::Admin));
        $this->assertTrue($treasurer->hasRole(Role::Treasurer));
        $this->assertNotSame($pin, $admin->pin_hash);
        $this->assertTrue(Hash::check($pin, $admin->pin_hash));
        $this->assertTrue(Hash::check($pin, PatrolGroup::query()->firstOrFail()->pin_hash));
    }

    public function test_houses_cover_occupied_vacant_and_turnover_cases(): void
    {
        $this->seedDemo();

        $vacant = House::query()->where('code', 'E-20')->sole();
        $turnover = House::query()->where('code', 'C-05')->sole();

        $this->assertSame(97, Occupancy::query()->count());
        $this->assertSame(0, $vacant->occupancies()->count());
        $this->assertSame(2, $turnover->occupancies()->count());
        $this->assertNotNull($turnover->occupancyOn('2026-09-15'));
        $this->assertNull($turnover->occupancyOn('2026-09-17'));
        $this->assertNotNull($turnover->occupancyOn('2026-09-20'));
        $this->assertSame(96, Occupancy::query()->activeOn('2026-09-10')->count());
        $this->assertSame(95, Occupancy::query()->activeOn('2026-09-17')->count());
    }

    public function test_september_sessions_are_complete_and_consistent(): void
    {
        $this->seedDemo();

        $sessions = PatrolSession::query()->orderBy('date')->get();
        $confirmed = $sessions->where('status', PatrolSessionStatus::Confirmed);
        $noSession = $sessions->where('status', PatrolSessionStatus::NoSession)->sole();

        $this->assertCount(30, $sessions);
        $this->assertCount(29, $confirmed);
        $this->assertSame('2026-09-12', $noSession->date->toDateString());
        $this->assertNotEmpty($noSession->no_session_reason);

        foreach ($confirmed as $session) {
            $recorded = (int) $session->contributions()->sum('amount');

            $this->assertSame($session->date->dayOfWeek, $session->group->weekday);
            $this->assertSame($recorded, $session->recorded_total);
            $this->assertSame($session->received_amount - $session->recorded_total, $session->difference);
            $this->assertSame($session->received_amount, CashTransaction::query()->findOrFail($session->cash_transaction_id)->amount);
            $this->assertSame(Occupancy::query()->activeOn($session->date)->count(), $session->contributions()->count());
            $this->assertContains($session->attendees()->count(), [2, 3]);
        }

        $withDifference = $confirmed->where('difference', '!=', 0)->sole();

        $this->assertSame('2026-09-18', $withDifference->date->toDateString());
        $this->assertSame(-500, $withDifference->difference);
        $this->assertNotEmpty($withDifference->difference_note);
    }

    public function test_cash_book_adds_up(): void
    {
        $this->seedDemo();

        $cash = $this->app->make(CashService::class);
        $summary = $cash->monthSummary('2026-09');
        $patrolContributions = (int) Contribution::query()->whereNotNull('patrol_session_id')->sum('amount');

        $this->assertSame(0, $summary->openingBalance);
        $this->assertSame(DemoTenantSeeder::OPENING_CASH, $summary->in(CashKind::OpeningBalance));
        $this->assertSame($patrolContributions - 500, $summary->in(CashKind::PatrolDeposit));
        $this->assertSame(15000, $summary->in(CashKind::DirectDeposit));
        $this->assertSame(1000000, $summary->out(CashKind::Expense));
        $this->assertSame(0, $summary->in(CashKind::LoanDisbursement));
        $this->assertSame(
            DemoTenantSeeder::OPENING_CASH + $patrolContributions - 500 + 15000 - 1000000,
            $cash->balanceAsOf('2026-09-30'),
        );
    }

    public function test_resident_balances_show_every_status(): void
    {
        $this->seedDemo();

        $jimpitan = DuesType::query()->sole();
        $occupancies = Occupancy::query()->get();
        $summaries = $this->app->make(BalanceService::class)->monthlySummaries($occupancies, '2026-09');
        $statuses = $summaries->map(fn ($summary) => $summary->status)->countBy(fn (BalanceStatus $status) => $status->value);

        $this->assertGreaterThan(0, $statuses['overpaid']);
        $this->assertGreaterThan(0, $statuses['settled']);
        $this->assertGreaterThan(0, $statuses['arrears']);
        $this->assertSame(
            (int) Contribution::query()->where('dues_type_id', $jimpitan->id)->sum('amount'),
            $summaries->sum(fn ($summary) => $summary->contributed),
        );

        // Penghuni lama C-05: 15 hari aktif; penghuni baru: 11 hari (20–30/09).
        $turnover = House::query()->where('code', 'C-05')->sole()->occupancies()->orderBy('starts_on')->get();

        $this->assertSame(15, $summaries[$turnover[0]->id]->activeDays);
        $this->assertSame(11, $summaries[$turnover[1]->id]->activeDays);
    }

    // DB-13
    public function test_running_the_seeder_twice_changes_nothing(): void
    {
        $this->seed(DemoTenantSeeder::class);

        $tables = ['tenants', 'users', 'houses', 'occupancies', 'dues_types', 'dues_rates', 'patrol_periods', 'patrol_groups',
            'patrol_members', 'patrol_sessions', 'session_attendances', 'contributions', 'expense_categories', 'loans',
            'cash_transactions', 'policy_notes'];
        $before = array_map(fn (string $table) => DB::table($table)->count(), array_combine($tables, $tables));

        $this->seed(DemoTenantSeeder::class);

        $after = array_map(fn (string $table) => DB::table($table)->count(), array_combine($tables, $tables));

        $this->assertSame($before, $after);
        $this->assertSame(1, $after['tenants']);
        $this->assertGreaterThan(2500, $after['contributions']);
    }

    public function test_it_does_not_touch_other_tenants(): void
    {
        $other = Tenant::factory()->create();

        $this->seedDemo();

        $this->app->make(TenantContext::class)->run($other, function (): void {
            $this->assertSame(0, House::query()->count());
            $this->assertSame(0, CashTransaction::query()->count());
        });
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $this->app->make(DemoTenantSeeder::class)->run();
            $this->fail('Seeder seharusnya menolak dijalankan di production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('production', $exception->getMessage());
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }

        $this->assertSame(0, Tenant::query()->count());
    }
}
