<?php

namespace Tests\Feature\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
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
use App\Services\BalanceService;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    private const HOME = '/griya-demo/bendahara';

    private Tenant $tenant;

    private TenantContext $context;

    private DuesType $jimpitan;

    /** Kelompok 2 = Selasa (jadwal malam ini, 13 Okt 2026). */
    private PatrolGroup $group;

    /** @var array<string, Occupancy> */
    private array $occupancies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Selasa, 13 Okt 2026 pukul 21.00; mulai pakai 1 Okt; tarif Rp 500.
        $this->travelTo(now()->parse('2026-10-13 21:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $this->group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(2, 2)->create();
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function resident(string $code, string $name, string $from = '2026-10-01', ?string $to = null): Occupancy
    {
        [$block, $number] = explode('-', $code);

        return $this->occupancies[$name] = $this->inTenant(fn () => Occupancy::factory()
            ->for(House::query()->firstOrCreate(['block' => $block, 'number' => $number]))
            ->between($from, $to)
            ->create(['resident_name' => $name]));
    }

    private function cash(string $date, CashKind $kind, int $amount, CashDirection $direction = CashDirection::In, array $extra = []): CashTransaction
    {
        return $this->inTenant(fn () => CashTransaction::factory()->create(['date' => $date, 'direction' => $direction, 'kind' => $kind, 'amount' => $amount, ...$extra]));
    }

    /**
     * Sesi pada $date; catatan = [nama penghuni => nominal].
     *
     * @param  array<string, int>  $records
     */
    private function night(string $date, PatrolSessionStatus $status, array $records = [], ?int $received = null): PatrolSession
    {
        return $this->inTenant(function () use ($date, $status, $records, $received): PatrolSession {
            $total = array_sum($records);
            $confirmed = $status === PatrolSessionStatus::Confirmed;
            $received = $confirmed ? ($received ?? $total) : null;
            $session = PatrolSession::factory()->create([
                'date' => $date, 'patrol_group_id' => $this->group->id, 'status' => $status,
                'recorded_total' => $total, 'received_amount' => $received, 'difference' => $confirmed ? $received - $total : null,
                'difference_note' => $confirmed && $received !== $total ? 'Receh tercecer' : null,
            ]);

            foreach ($records as $name => $amount) {
                Contribution::factory()->forOccupancy($this->occupancies[$name])->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);
            }

            if ($confirmed && $received > 0) {
                $session->update(['cash_transaction_id' => CashTransaction::factory()->create(['date' => $date, 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => $received, 'patrol_session_id' => $session->id])->id]);
            }

            return $session;
        });
    }

    /** Isi semua malam 1–12 Okt (kecuali $skip) dengan sesi terkonfirmasi tanpa catatan, supaya tidak dihitung terlewat. */
    private function fillPastNights(array $skip = []): void
    {
        foreach (range(1, 12) as $day) {
            if (! in_array($day, $skip, true)) {
                $this->night(sprintf('2026-10-%02d', $day), PatrolSessionStatus::Confirmed);
            }
        }
    }

    // F08-01
    public function test_income_today_this_month_and_cash_balance_are_correct(): void
    {
        $this->resident('A-01', 'Pak Satu');
        $this->cash('2026-10-01', CashKind::OpeningBalance, 2000000);
        $this->cash('2026-10-05', CashKind::PatrolDeposit, 40000);
        $this->cash('2026-10-13', CashKind::PatrolDeposit, 30000);
        $this->cash('2026-10-13', CashKind::DirectDeposit, 15000);
        // Pinjaman masuk kas bukan pemasukan jimpitan warga.
        $this->cash('2026-10-13', CashKind::LoanDisbursement, 500000);
        $this->cash('2026-10-08', CashKind::Expense, 100000, CashDirection::Out, ['expense_category_id' => $this->inTenant(fn () => ExpenseCategory::factory()->create()->id)]);
        // Besok belum dihitung.
        $this->cash('2026-10-14', CashKind::DirectDeposit, 9999);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Home')
            ->where('overview.today', '2026-10-13')
            ->where('overview.month', '2026-10')
            ->where('overview.cash.balance', 2485000)
            ->where('overview.cash.in_today', 45000)
            ->where('overview.cash.in_month', 94999)
            ->where('overview.cash.out_month', 100000)
            ->where('overview.isEmpty', false));

        $this->assertSame(2485000, $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-10-13')));
    }

    // F08-02
    public function test_arrears_list_is_sorted_from_the_largest_and_only_active_residents(): void
    {
        // 13 hari × 500 = 6.500 kewajiban masing-masing.
        $this->resident('A-01', 'Pak Kecil');
        $this->resident('A-02', 'Bu Besar');
        $this->resident('A-03', 'Pak Sedang');
        $this->resident('A-04', 'Bu Lunas');
        $this->resident('A-05', 'Pak Keempat');
        // Sudah pindah 5 Okt dengan tunggakan: bukan penghuni aktif, tidak ikut.
        $this->resident('B-01', 'Pak Pindah', '2026-10-01', '2026-10-05');
        $this->fillPastNights();
        $this->night('2026-10-13', PatrolSessionStatus::Confirmed, ['Pak Kecil' => 6000, 'Pak Sedang' => 3000, 'Bu Lunas' => 6500, 'Pak Keempat' => 5000]);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('overview.arrears.count', 4)
            ->where('overview.arrears.total', 500 + 6500 + 3500 + 1500)
            ->has('overview.arrears.top', 3)
            ->where('overview.arrears.top.0.code', 'A-02')
            ->where('overview.arrears.top.0.resident', 'Bu Besar')
            ->where('overview.arrears.top.0.balance', -6500)
            ->where('overview.arrears.top.1.resident', 'Pak Sedang')
            ->where('overview.arrears.top.1.balance', -3500)
            ->where('overview.arrears.top.2.resident', 'Pak Keempat')
            ->where('overview.arrears.top.2.balance', -1500)
            ->where('overview.houses', ['total' => 6, 'occupied' => 5, 'vacant' => 1]));

        // Angkanya sama dengan BalanceService.
        $this->assertSame(-6500, $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancies['Bu Besar'], '2026-10-13')->balance));
    }

    // F08-03
    public function test_tonight_session_status_covers_all_states(): void
    {
        $this->resident('A-01', 'Pak Satu');
        $this->resident('A-02', 'Bu Dua');
        $this->fillPastNights();

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('overview.tonight.date', '2026-10-13')
            ->where('overview.tonight.status', 'none')
            ->where('overview.tonight.group', 'Kelompok 2')
            ->where('overview.tonight.session_id', null)
            ->where('overview.tonight.houses', 2));

        $session = $this->night('2026-10-13', PatrolSessionStatus::Open, ['Pak Satu' => 1000]);
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('overview.tonight.status', 'open')
            ->where('overview.tonight.session_id', $session->id)
            ->where('overview.tonight.checked', 1)
            ->where('overview.tonight.houses', 2)
            ->where('overview.tonight.total', 1000));

        $this->inTenant(fn () => $session->update(['status' => PatrolSessionStatus::Submitted]));
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('overview.tonight.status', 'submitted')
            ->has('overview.attention.waiting', 1)
            ->where('overview.attention.waiting.0.id', $session->id));

        $this->inTenant(fn () => $session->update(['status' => PatrolSessionStatus::Confirmed, 'received_amount' => 1000, 'difference' => 0]));
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page->where('overview.tonight.status', 'confirmed')->where('overview.attention.waiting', []));

        // Dini hari Rabu masih malam Selasa.
        $this->travelTo(now()->parse('2026-10-14 02:00:00', 'Asia/Jakarta'));
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page->where('overview.tonight.date', '2026-10-13')->where('overview.tonight.status', 'confirmed'));
    }

    public function test_tonight_recorded_as_no_session_shows_its_reason(): void
    {
        $this->fillPastNights();
        $this->inTenant(fn () => PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-10-13']));

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->where('overview.tonight.status', 'no_session')
            ->where('overview.tonight.reason', 'Hujan deras')
            ->where('overview.tonight.session_id', null));
    }

    // F08-04
    public function test_sessions_with_a_difference_show_until_their_month_is_closed(): void
    {
        $this->resident('A-01', 'Pak Satu');
        $this->tenant->update(['go_live_date' => '2026-09-01']);
        $this->inTenant(function (): void {
            foreach (range(1, 30) as $day) {
                $this->night(sprintf('2026-09-%02d', $day), PatrolSessionStatus::Confirmed, $day === 20 ? ['Pak Satu' => 2000] : [], $day === 20 ? 1000 : null);
            }
        });
        $this->fillPastNights([6]);
        $short = $this->night('2026-10-06', PatrolSessionStatus::Confirmed, ['Pak Satu' => 5000], 4500);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->has('overview.attention.differences', 2)
            // Terbaru dulu.
            ->where('overview.attention.differences.0.id', $short->id)
            ->where('overview.attention.differences.0.date', '2026-10-06')
            ->where('overview.attention.differences.0.difference', -500)
            ->where('overview.attention.differences.0.note', 'Receh tercecer')
            ->where('overview.attention.differences.1.date', '2026-09-20')
            ->where('overview.attention.differences.1.difference', -1000));

        // Buku September ditutup: selisihnya dianggap selesai.
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-09']));
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->has('overview.attention.differences', 1)
            ->where('overview.attention.differences.0.date', '2026-10-06'));
    }

    // F08-05
    public function test_past_nights_without_session_or_note_are_flagged(): void
    {
        $this->fillPastNights([3, 9, 10]);
        $this->inTenant(fn () => PatrolSession::factory()->noSession('Hujan')->create(['date' => '2026-10-09']));

        // Malam ini (13 Okt) belum dimulai, tetapi belum terhitung terlewat.
        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page->where('overview.attention.missed', ['2026-10-10', '2026-10-03']));
    }

    // F08-06
    public function test_remaining_loan_is_shown(): void
    {
        $loan = $this->inTenant(fn () => Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-10-01']));
        $this->cash('2026-10-10', CashKind::LoanRepayment, 500000, CashDirection::Out, ['loan_id' => $loan->id]);

        $this->get(self::HOME)->assertInertia(fn (Assert $page) => $page
            ->has('overview.loans', 1)
            ->where('overview.loans.0.lender', 'Kas Bapak-bapak')
            ->where('overview.loans.0.principal', 1500000)
            ->where('overview.loans.0.outstanding', 1000000));
    }

    // F08-07
    public function test_new_tenant_without_any_data_renders_an_empty_state_not_an_error(): void
    {
        $this->tenant->update(['go_live_date' => null]);
        $this->inTenant(fn () => PatrolGroup::query()->delete());

        $this->get(self::HOME)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('overview.isEmpty', true)
            ->where('overview.cash', ['balance' => 0, 'in_today' => 0, 'in_month' => 0, 'out_month' => 0, 'month_change' => 0])
            ->where('overview.tonight.status', 'none')
            ->where('overview.tonight.group', null)
            ->where('overview.tonight.houses', 0)
            ->where('overview.attention.waiting', [])
            ->where('overview.attention.differences', [])
            ->where('overview.arrears', ['count' => 0, 'total' => 0, 'top' => []])
            ->where('overview.houses', ['total' => 0, 'occupied' => 0, 'vacant' => 0])
            ->where('overview.loans', []));
    }
}
