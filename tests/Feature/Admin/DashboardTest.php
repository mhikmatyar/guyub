<?php

namespace Tests\Feature\Admin;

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
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    private User $admin;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Selasa, 13 Okt 2026 pukul 14.00: malam ronda yang berjalan masih 13 Okt (belum dimulai).
        $this->travelTo(now()->parse('2026-10-13 14:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-09-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Hadi']);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function seedActivity(): void
    {
        $this->inTenant(function (): void {
            $jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-09-01']);
            $group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-09-01', 'ends_on' => '2026-12-31']), 'period')->numbered(2, 2)->create();
            $paying = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '01']))->between('2026-10-01')->create(['resident_name' => 'Pak Rajin']);
            Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '02']))->between('2026-10-01')->create(['resident_name' => 'Bu Telat']);
            House::factory()->create(['block' => 'B', 'number' => '05']);
            $fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
            $konsumsi = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda']);

            CashTransaction::factory()->create(['date' => '2026-09-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1000000]);

            // September terisi penuh supaya tidak ada malam terlewat di bulan lalu.
            foreach (range(1, 30) as $day) {
                PatrolSession::factory()->create(['date' => sprintf('2026-09-%02d', $day), 'patrol_group_id' => $group->id, 'status' => PatrolSessionStatus::Confirmed, 'received_amount' => 0, 'difference' => 0]);
            }

            // Oktober: 1–10 terkonfirmasi (3 Okt berselisih, 7 Okt tidak ada ronda), 11 Okt menunggu, 12 Okt kosong.
            foreach (range(1, 11) as $day) {
                $date = sprintf('2026-10-%02d', $day);

                if ($day === 7) {
                    PatrolSession::factory()->noSession('Hujan deras')->create(['date' => $date]);

                    continue;
                }

                $amount = $day === 5 ? 9000 : 6500;
                $received = $day === 3 ? $amount - 500 : $amount;
                $confirmed = $day !== 11;
                $session = PatrolSession::factory()->create([
                    'date' => $date, 'patrol_group_id' => $group->id,
                    'status' => $confirmed ? PatrolSessionStatus::Confirmed : PatrolSessionStatus::Submitted,
                    'recorded_total' => $amount, 'received_amount' => $confirmed ? $received : null, 'difference' => $confirmed ? $received - $amount : null,
                    'difference_note' => $day === 3 ? 'Receh tercecer' : null,
                ]);
                Contribution::factory()->forOccupancy($paying)->for($jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);

                if ($confirmed) {
                    CashTransaction::factory()->create(['date' => $date, 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => $received, 'patrol_session_id' => $session->id]);
                }
            }

            CashTransaction::factory()->create(['date' => '2026-10-04', 'direction' => CashDirection::In, 'kind' => CashKind::DirectDeposit, 'amount' => 20000]);
            CashTransaction::factory()->create(['date' => '2026-10-06', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 30000, 'expense_category_id' => $fasum->id]);
            CashTransaction::factory()->create(['date' => '2026-10-08', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 10000, 'expense_category_id' => $konsumsi->id]);
            $loan = Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-09-01']);
            CashTransaction::factory()->create(['date' => '2026-10-09', 'direction' => CashDirection::Out, 'kind' => CashKind::LoanRepayment, 'amount' => 500000, 'loan_id' => $loan->id]);
        });
    }

    // F08-08
    public function test_admin_dashboard_has_number_cards_one_chart_and_attention_list(): void
    {
        $this->seedActivity();
        $this->actingAs($this->admin);

        // Masuk Oktober: 8 malam × 6.500 + 9.000 − 500 (selisih) + 20.000 langsung.
        $patrol = 8 * 6500 + 9000 - 500;

        $this->get('/griya-demo/admin')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Home')
            ->where('overview.today', '2026-10-13')
            ->where('overview.cash.balance', 1000000 + $patrol + 20000 - 540000)
            ->where('overview.cash.in_month', $patrol + 20000)
            ->where('overview.cash.out_month', 540000)
            ->where('overview.cash.month_change', $patrol + 20000 - 540000)
            ->where('overview.houses', ['total' => 3, 'occupied' => 2, 'vacant' => 1])
            ->where('overview.loans.0.outstanding', 1000000)
            // Bu Telat: 13 hari × 500 tanpa setoran.
            ->where('overview.arrears.count', 1)
            ->where('overview.arrears.total', 6500)
            ->where('overview.arrears.top.0.code', 'A-02')
            // Catatan kaki kartu.
            ->where('details.opening_balance', 1000000)
            ->where('details.patrol_deposits', $patrol)
            ->where('details.direct_deposits', 20000)
            ->where('details.income_nights', 9)
            ->where('details.out_count', 3)
            // Dua penggunaan terbesar; cicilan pinjaman (tanpa kategori keperluan) ikut dihitung.
            ->where('details.usage', [['name' => 'Pengembalian pinjaman', 'percent' => 93], ['name' => 'Pembangunan fasum', 'percent' => 5]])
            ->where('details.vacant_codes', ['B-05'])
            // Grafik: satu batang per hari di bulan berjalan.
            ->has('bars', 31)
            ->where('bars.0', ['date' => '2026-10-01', 'amount' => 6500, 'state' => 'paid'])
            ->where('bars.2', ['date' => '2026-10-03', 'amount' => 6000, 'state' => 'paid'])
            ->where('bars.4.amount', 9000)
            ->where('bars.6', ['date' => '2026-10-07', 'amount' => 0, 'state' => 'no_session'])
            // Belum dikunci: total catatan petugas.
            ->where('bars.10', ['date' => '2026-10-11', 'amount' => 6500, 'state' => 'paid'])
            ->where('bars.11', ['date' => '2026-10-12', 'amount' => 0, 'state' => 'none'])
            // Malam ini belum dimulai dan hari-hari sesudahnya belum tiba.
            ->where('bars.12.state', 'future')
            ->where('bars.30.state', 'future')
            // Perlu perhatian.
            ->has('overview.attention.waiting', 1)
            ->where('overview.attention.waiting.0.date', '2026-10-11')
            ->has('overview.attention.differences', 1)
            ->where('overview.attention.differences.0.difference', -500)
            ->where('overview.attention.missed', ['2026-10-12'])
            ->where('closingDue', '2026-09')
            ->where('nights.tonight.status', 'none'));
    }

    // F08-09
    public function test_admin_dashboard_numbers_match_the_treasurer_home(): void
    {
        $this->seedActivity();

        $this->actingAs($this->admin);
        $admin = $this->get('/griya-demo/admin')->viewData('page')['props']['overview'];

        auth()->logout();
        $this->flushSession();
        $this->actingAs($this->treasurer);
        $treasurer = $this->get('/griya-demo/bendahara')->viewData('page')['props']['overview'];

        $this->assertSame($treasurer, $admin);
        $this->assertNotSame(0, $admin['cash']['balance']);
    }

    public function test_empty_tenant_renders_without_error(): void
    {
        $this->actingAs($this->admin);

        $this->get('/griya-demo/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('overview.isEmpty', true)
            ->where('overview.cash.balance', 0)
            ->where('details.usage', [])
            ->where('details.vacant_codes', [])
            ->has('bars', 31)
            ->where('overview.attention.differences', []));
    }

    public function test_dashboard_is_for_admins_only(): void
    {
        $this->actingAs($this->treasurer);
        $this->get('/griya-demo/admin')->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/griya-demo/admin')->assertRedirect('/griya-demo/login');
    }
}
