<?php

namespace Tests\Feature\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\AuditLog;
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
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookClosingTest extends TestCase
{
    use RefreshDatabase;

    private const CASH = '/griya-demo/bendahara/kas';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private House $house;

    private Occupancy $occupancy;

    private DuesType $jimpitan;

    private PatrolGroup $group;

    private ExpenseCategory $fasum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 2 Desember: November sudah berakhir, Desember masih berjalan. Mulai pakai 1 Oktober.
        $this->travelTo(now()->parse('2026-12-02 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);
            $this->house = House::factory()->create(['block' => 'A', 'number' => '07']);
            $this->occupancy = Occupancy::factory()->for($this->house)->between('2026-10-01')->create(['resident_name' => 'Bu Rina']);
            $this->group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 1)->create();
            $this->fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);

            CashTransaction::factory()->create(['date' => '2026-10-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1000000, 'description' => 'Saldo awal']);
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * Isi semua malam satu bulan dengan sesi terkonfirmasi (A-07 setor Rp 500 tiap malam),
     * kecuali tanggal di $skip.
     *
     * @param  list<int>  $skip
     */
    private function fillMonth(string $month, array $skip = []): void
    {
        $this->inTenant(function () use ($month, $skip): void {
            $days = (int) now()->parse("{$month}-01")->daysInMonth;

            foreach (range(1, $days) as $day) {
                if (in_array($day, $skip, true)) {
                    continue;
                }

                $this->night(sprintf('%s-%02d', $month, $day));
            }
        });
    }

    private function night(string $date, PatrolSessionStatus $status = PatrolSessionStatus::Confirmed, int $amount = 500): PatrolSession
    {
        $confirmed = $status === PatrolSessionStatus::Confirmed;
        $session = PatrolSession::factory()->create([
            'date' => $date, 'patrol_group_id' => $this->group->id, 'status' => $status,
            'recorded_total' => $amount, 'received_amount' => $confirmed ? $amount : null, 'difference' => $confirmed ? 0 : null,
        ]);
        Contribution::factory()->forOccupancy($this->occupancy)->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);

        if ($confirmed) {
            $cash = CashTransaction::factory()->create(['date' => $date, 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => $amount, 'patrol_session_id' => $session->id, 'description' => 'Jimpitan Kelompok 1']);
            $session->update(['cash_transaction_id' => $cash->id]);
        }

        return $session;
    }

    private function close(mixed $month): TestResponse
    {
        return $this->from(self::CASH)->post(self::CASH.'/tutup-buku', ['month' => $month]);
    }

    private function closing(string $month): ?BookClosing
    {
        return $this->inTenant(fn () => BookClosing::query()->where('month', $month)->first());
    }

    // F19-01
    public function test_closing_a_finished_month_stores_a_snapshot(): void
    {
        $this->fillMonth('2026-10');
        $this->inTenant(function (): void {
            CashTransaction::factory()->create(['date' => '2026-10-20', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 6000, 'expense_category_id' => $this->fasum->id, 'description' => 'Cat pagar']);
            $loan = Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-10-01']);
            CashTransaction::factory()->create(['date' => '2026-10-25', 'direction' => CashDirection::Out, 'kind' => CashKind::LoanRepayment, 'amount' => 4000, 'loan_id' => $loan->id, 'description' => 'Cicilan']);
            // Cicilan bulan berikutnya tidak ikut potret Oktober.
            CashTransaction::factory()->create(['date' => '2026-11-05', 'direction' => CashDirection::Out, 'kind' => CashKind::LoanRepayment, 'amount' => 1000, 'loan_id' => $loan->id, 'description' => 'Cicilan']);
        });

        $this->close('2026-10')->assertRedirect(self::CASH.'?bulan=2026-10')->assertSessionHas('status');

        $closing = $this->closing('2026-10');
        $this->assertNotNull($closing);
        $this->assertSame($this->treasurer->id, $closing->closed_by);
        $this->assertTrue(now()->equalTo($closing->closed_at));
        $this->assertNull($closing->revised_at);

        // Kas: saldo awal bulan 0; masuk 1.000.000 + 31 × 500; keluar 6.000 + 4.000.
        $cash = $closing->snapshot['cash'];
        $this->assertSame(0, $cash['opening_balance']);
        $this->assertSame(1015500, $cash['total_in']);
        $this->assertSame(10000, $cash['total_out']);
        $this->assertSame(1005500, $cash['closing_balance']);
        $this->assertSame(15500, $cash['jimpitan_income']);
        $this->assertEquals($this->inTenant(fn () => $this->app->make(CashService::class)->monthSummary('2026-10')->toArray()), $cash);

        $this->assertEquals([
            ['name' => 'Pembangunan fasum', 'amount' => 6000, 'percent' => 60],
            ['name' => 'Pengembalian pinjaman', 'amount' => 4000, 'percent' => 40],
        ], $closing->snapshot['usage']);
        $this->assertSame(1496000, $closing->snapshot['loans'][0]['outstanding']);

        // Per penghuni: 31 hari × 500 kewajiban, 31 × 500 setoran → lunas.
        $this->assertCount(1, $closing->snapshot['occupancies']);
        $resident = $closing->snapshot['occupancies'][0];
        $this->assertSame('A-07', $resident['house']);
        $this->assertSame('Bu Rina', $resident['resident']);
        $this->assertSame(15500, $resident['contributed']);
        $this->assertSame(15500, $resident['obligation']);
        $this->assertSame(0, $resident['closing_balance']);
        $this->assertSame(31, $resident['paid_days']);
        $this->assertArrayNotHasKey('days', $resident);
        $this->assertSame($this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancy, '2026-10-31')->balance), $resident['closing_balance']);

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'book.closed')->sole());
        $this->assertSame($this->treasurer->id, $log->actor_id);
        $this->assertEquals(['month' => '2026-10', 'closing_balance' => 1005500], $log->new_values);
    }

    public function test_night_recorded_as_no_session_does_not_block_closing(): void
    {
        $this->fillMonth('2026-10', [12]);
        $this->inTenant(fn () => PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-10-12']));

        $this->close('2026-10')->assertSessionHasNoErrors();

        $this->assertNotNull($this->closing('2026-10'));
    }

    // F19-02
    public function test_unfinished_nights_block_closing_and_are_listed(): void
    {
        $this->fillMonth('2026-10', [5, 9, 20]);
        $this->inTenant(function (): void {
            $this->night('2026-10-05', PatrolSessionStatus::Open);
            $this->night('2026-10-09', PatrolSessionStatus::Submitted);
            // 20 Okt: tidak ada sesi maupun keterangan.
        });

        $response = $this->close('2026-10');
        $response->assertSessionHasErrors('month');
        $this->assertSame('Masih ada 3 malam yang belum beres: 05/10, 09/10, 20/10.', session('errors')->first('month'));
        $this->assertNull($this->closing('2026-10'));

        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('closing.state', 'blocked')
            ->has('closing.blockers', 3)
            ->where('closing.blockers.0.date', '2026-10-05')
            ->where('closing.blockers.0.reason', 'Sesi belum diserahkan petugas')
            ->where('closing.blockers.1.date', '2026-10-09')
            ->where('closing.blockers.1.reason', 'Setoran belum dicocokkan')
            ->where('closing.blockers.2.date', '2026-10-20')
            ->where('closing.blockers.2.reason', 'Belum ada sesi maupun keterangan')
            ->where('closing.blockers.2.session_id', null));
    }

    // F19-03
    public function test_closing_the_same_month_twice_is_rejected(): void
    {
        $this->fillMonth('2026-10');

        $this->close('2026-10')->assertSessionHasNoErrors();
        $this->close('2026-10')->assertSessionHasErrors('month');

        $this->assertSame(1, $this->inTenant(fn () => BookClosing::query()->count()));
        $this->assertSame(1, $this->inTenant(fn () => AuditLog::query()->where('action', 'book.closed')->count()));
    }

    // F19-04
    public function test_running_month_skipped_month_and_unknown_months_are_rejected(): void
    {
        $this->fillMonth('2026-10');
        $this->fillMonth('2026-11');

        // Desember masih berjalan; November tidak boleh mendahului Oktober; September sebelum mulai pakai.
        foreach (['2026-12', '2027-01', '2026-11', '2026-09', '2026-13', 'November', '', null] as $month) {
            $this->close($month)->assertSessionHasErrors('month');
        }

        $this->assertSame(0, $this->inTenant(fn () => BookClosing::query()->count()));
        $this->get(self::CASH.'?bulan=2026-11')->assertInertia(fn (Assert $page) => $page->where('closing.state', 'waiting')->where('closing.next', '2026-10'));
        $this->get(self::CASH.'?bulan=2026-12')->assertInertia(fn (Assert $page) => $page->where('closing.state', 'running'));
        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page->where('closing.state', 'ready')->where('closing.blockers', []));

        // Berurutan: Oktober dulu, baru November.
        $this->close('2026-10')->assertSessionHasNoErrors();
        $this->close('2026-11')->assertSessionHasNoErrors();
        $this->assertSame(['2026-10', '2026-11'], $this->inTenant(fn () => BookClosing::query()->orderBy('month')->pluck('month')->all()));
    }

    // F19-05
    public function test_closed_month_rejects_new_transactions(): void
    {
        $this->fillMonth('2026-10');
        $this->close('2026-10');
        $before = $this->inTenant(fn () => [CashTransaction::query()->count(), Contribution::query()->count()]);
        $loan = $this->inTenant(fn () => Loan::factory()->create(['borrowed_on' => '2026-10-01']));

        $this->post('/griya-demo/bendahara/setoran/langsung', ['house_id' => $this->house->id, 'amount' => 5000, 'date' => '2026-10-15', 'client_uuid' => (string) Str::uuid()])
            ->assertSessionHasErrors('date');
        $this->post(self::CASH.'/pengeluaran', ['expense_category_id' => $this->fasum->id, 'amount' => 5000, 'date' => '2026-10-15', 'description' => 'Susulan', 'client_uuid' => (string) Str::uuid()])
            ->assertSessionHasErrors('date');
        $this->post(self::CASH."/pinjaman/{$loan->id}/cicilan", ['amount' => 5000, 'date' => '2026-10-15', 'client_uuid' => (string) Str::uuid()])
            ->assertSessionHasErrors('date');
        $this->post(self::CASH.'/pinjaman', ['lender_name' => 'Kas RT', 'purpose' => 'Gapura', 'principal' => 5000, 'borrowed_on' => '2026-10-15', 'disbursed_to_cash' => true, 'client_uuid' => (string) Str::uuid()])
            ->assertSessionHasErrors('borrowed_on');
        $this->assertStringContainsString('koreksi', session('errors')->first('borrowed_on'));
        // Malam di bulan tertutup sudah terisi semua, jadi "tidak ada ronda" pun ditolak.
        $this->post('/griya-demo/malam/tidak-ada-sesi', ['date' => '2026-10-15', 'reason' => 'Hujan'])->assertSessionHasErrors('date');

        $this->assertSame($before, $this->inTenant(fn () => [CashTransaction::query()->count(), Contribution::query()->count()]));

        // Bulan sesudahnya tetap terbuka.
        $this->post('/griya-demo/bendahara/setoran/langsung', ['house_id' => $this->house->id, 'amount' => 5000, 'date' => '2026-11-15', 'client_uuid' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
    }

    // F19-06
    public function test_correction_after_closing_labels_the_month_as_revised(): void
    {
        $this->fillMonth('2026-10');
        $this->close('2026-10');
        $record = $this->inTenant(fn () => Contribution::query()->whereDate('date', '2026-10-10')->sole());

        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('closed', true)
            ->where('revised', false)
            ->where('closing.state', 'closed')
            ->where('closing.closed_by', 'Bu Sari')
            ->where('closing.revised_at', null));

        $this->travel(1)->days();
        $this->post("/griya-demo/bendahara/koreksi/setoran/{$record->id}", ['amount' => 1000, 'reason' => 'Ralat setelah tutup buku'])->assertSessionHasNoErrors();

        $this->assertTrue($this->closing('2026-10')->isRevised());
        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('closed', true)
            ->where('revised', true)
            ->where('fromSnapshot', false)
            ->where('closing.state', 'closed')
            ->whereNot('closing.revised_at', null));
    }

    // F19-07
    public function test_closed_month_shows_the_numbers_stored_at_closing(): void
    {
        $this->fillMonth('2026-10');
        $live = $this->get(self::CASH.'?bulan=2026-10')->viewData('page')['props'];
        $this->assertFalse($live['fromSnapshot']);

        $this->close('2026-10');

        // Sama dengan hitungan saat ditutup.
        $expected = ['opening' => 0, 'in' => 1015500, 'out' => 0, 'closing' => 1015500];
        $this->assertSame($expected, $live['summary']);
        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page->where('fromSnapshot', true)->where('summary', $expected));

        // Angka tampilan berasal dari potret: perubahan potret langsung terlihat, walau transaksinya tidak berubah.
        $this->inTenant(function (): void {
            $closing = BookClosing::query()->sole();
            $closing->update(['snapshot' => array_replace_recursive($closing->snapshot, ['cash' => ['closing_balance' => 777]])]);
        });
        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page->where('summary.closing', 777));

        // Bulan berikutnya (belum ditutup) tetap dihitung langsung, dengan saldo awal dari transaksi.
        $this->get(self::CASH.'?bulan=2026-11')->assertInertia(fn (Assert $page) => $page->where('fromSnapshot', false)->where('summary.opening', 1015500));
    }

    public function test_only_treasurers_can_close_the_books(): void
    {
        $this->fillMonth('2026-10');

        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());
        $this->close('2026-10')->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->close('2026-10')->assertRedirect('/griya-demo/login');

        $this->assertNull($this->closing('2026-10'));
    }
}
