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
use LogicException;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/griya-demo/bendahara';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private House $house;

    private Occupancy $occupancy;

    private DuesType $jimpitan;

    private PatrolGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-13 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-09-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-09-01']);
            $this->house = House::factory()->create(['block' => 'A', 'number' => '07']);
            $this->occupancy = Occupancy::factory()->for($this->house)->between('2026-09-01')->create(['resident_name' => 'Bu Rina']);
            $this->group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-09-01', 'ends_on' => '2026-12-31']), 'period')->numbered(2, 2)->create();
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * Sesi terkunci pada $date dengan satu catatan A-07 sebesar $amount; uang diterima cocok.
     *
     * @return array{0: PatrolSession, 1: Contribution}
     */
    private function lockedNight(string $date = '2026-10-06', int $amount = 500, PatrolSessionStatus $status = PatrolSessionStatus::Confirmed): array
    {
        return $this->inTenant(function () use ($date, $amount, $status): array {
            $confirmed = $status === PatrolSessionStatus::Confirmed;
            $session = PatrolSession::factory()->create([
                'date' => $date, 'patrol_group_id' => $this->group->id, 'status' => $status,
                'recorded_total' => $amount, 'received_amount' => $confirmed ? $amount : null, 'difference' => $confirmed ? 0 : null,
            ]);
            $contribution = Contribution::factory()->forOccupancy($this->occupancy)->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);

            if ($confirmed && $amount > 0) {
                $cash = CashTransaction::factory()->create(['date' => $date, 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => $amount, 'patrol_session_id' => $session->id, 'description' => 'Jimpitan Kelompok 2']);
                $session->update(['cash_transaction_id' => $cash->id]);
            }

            return [$session, $contribution];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function correct(string $what, int $id, array $data): TestResponse
    {
        return $this->from(self::BASE.'/setoran')->post(self::BASE."/koreksi/{$what}/{$id}", $data);
    }

    private function balance(string $asOf = '2026-10-13'): int
    {
        return $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancy, $asOf)->balance);
    }

    private function cashBalance(): int
    {
        return $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31'));
    }

    private function logs(): int
    {
        return $this->inTenant(fn () => AuditLog::query()->count());
    }

    // F10-01
    public function test_correcting_a_locked_session_record_changes_the_value_and_the_resident_balance(): void
    {
        [$session, $contribution] = $this->lockedNight();
        // 43 hari (1 Sep–13 Okt) × Rp 500 = 21.500; setor 500.
        $this->assertSame(-21000, $this->balance());

        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => 'Petugas salah ketik'])
            ->assertRedirect(self::BASE.'/setoran')
            ->assertSessionHas('status');

        $this->assertSame(1000, $this->inTenant(fn () => $contribution->fresh())->amount);
        $this->assertSame(-20500, $this->balance());

        // Total catatan dan selisih sesi ikut dihitung ulang; uang kas tidak berubah.
        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(PatrolSessionStatus::Confirmed, $session->status);
        $this->assertSame(1000, $session->recorded_total);
        $this->assertSame(500, $session->received_amount);
        $this->assertSame(-500, $session->difference);
        $this->assertSame(500, $this->cashBalance());

        // Menjadi 0 (wadah kosong) juga boleh untuk catatan ronda.
        $this->correct('setoran', $contribution->id, ['amount' => 0, 'reason' => 'Ternyata wadah kosong'])->assertSessionHasNoErrors();
        $this->assertSame(-21500, $this->balance());
        $this->assertSame(500, $this->inTenant(fn () => $session->fresh())->difference);
    }

    // F10-02
    public function test_correction_without_a_reason_is_rejected(): void
    {
        [$session, $contribution] = $this->lockedNight();
        $expense = $this->inTenant(fn () => CashTransaction::factory()->create(['date' => '2026-10-05', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 250000, 'expense_category_id' => ExpenseCategory::factory()->create()->id]));

        foreach ([[], ['reason' => null], ['reason' => ''], ['reason' => '   ']] as $reason) {
            $this->correct('setoran', $contribution->id, ['amount' => 1000, ...$reason])->assertSessionHasErrors('reason');
            $this->correct('pengeluaran', $expense->id, ['amount' => 200000, ...$reason])->assertSessionHasErrors('reason');
            $this->correct('sesi', $session->id, ['amount' => 400, ...$reason])->assertSessionHasErrors('reason');
        }

        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => str_repeat('a', 256)])->assertSessionHasErrors('reason');

        $this->assertSame(500, $this->inTenant(fn () => $contribution->fresh())->amount);
        $this->assertSame(250000, $this->inTenant(fn () => $expense->fresh())->amount);
        $this->assertSame(500, $this->inTenant(fn () => $session->fresh())->received_amount);
        $this->assertSame(0, $this->logs());
    }

    public function test_invalid_or_unchanged_amounts_are_rejected(): void
    {
        [, $contribution] = $this->lockedNight();

        foreach ([null, '', -1, 500.5, '1.000', 'banyak', 1000000001] as $amount) {
            $this->correct('setoran', $contribution->id, ['amount' => $amount, 'reason' => 'x'])->assertSessionHasErrors('amount');
        }

        // Nominal sama dengan yang sekarang: tidak ada yang dikoreksi.
        $this->correct('setoran', $contribution->id, ['amount' => 500, 'reason' => 'Sama saja'])->assertSessionHasErrors('amount');

        $this->assertSame(0, $this->logs());
    }

    // F10-03
    public function test_audit_log_records_who_when_old_value_new_value_and_reason(): void
    {
        [, $contribution] = $this->lockedNight();

        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => '  Petugas salah ketik  ']);

        $log = $this->inTenant(fn () => AuditLog::query()->sole());
        $this->assertSame('contribution.corrected', $log->action);
        $this->assertTrue($this->inTenant(fn () => $log->actor->is($this->treasurer)));
        $this->assertTrue($this->inTenant(fn () => $log->subject->is($contribution)));
        // Kolom JSON tidak menjamin urutan kunci, jadi dibandingkan tanpa urutan.
        $this->assertEquals(['amount' => 500, 'recorded_total' => 500, 'difference' => 0, 'date' => '2026-10-06', 'house' => 'A-07'], $log->old_values);
        $this->assertEquals(['amount' => 1000, 'recorded_total' => 1000, 'difference' => -500], $log->new_values);
        $this->assertSame('Petugas salah ketik', $log->reason);
        $this->assertTrue(now()->equalTo($log->created_at));
    }

    // F10-04
    public function test_correcting_an_expense_adjusts_the_cash_balance_and_is_audited(): void
    {
        $expense = $this->inTenant(function (): CashTransaction {
            CashTransaction::factory()->create(['date' => '2026-09-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1000000]);

            return CashTransaction::factory()->create(['date' => '2026-10-05', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 250000, 'description' => 'Cat pagar', 'expense_category_id' => ExpenseCategory::factory()->create()->id]);
        });
        $this->assertSame(750000, $this->cashBalance());

        $this->correct('pengeluaran', $expense->id, ['amount' => 200000, 'reason' => 'Salah baca nota'])->assertSessionHasNoErrors();

        $this->assertSame(200000, $this->inTenant(fn () => $expense->fresh())->amount);
        $this->assertSame(800000, $this->cashBalance());

        $log = $this->inTenant(fn () => AuditLog::query()->sole());
        $this->assertSame('expense.corrected', $log->action);
        $this->assertSame(250000, $log->old_values['amount']);
        $this->assertSame('Cat pagar', $log->old_values['description']);
        $this->assertSame(['amount' => 200000], $log->new_values);
        $this->assertSame('Salah baca nota', $log->reason);

        // Pengeluaran tidak bisa dijadikan 0, dan transaksi selain pengeluaran tidak lewat jalur ini.
        $this->correct('pengeluaran', $expense->id, ['amount' => 0, 'reason' => 'Batal'])->assertSessionHasErrors('amount');
        $opening = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::OpeningBalance)->sole());
        $this->correct('pengeluaran', $opening->id, ['amount' => 5, 'reason' => 'Coba-coba'])->assertSessionHasErrors('amount');
        $this->assertSame(800000, $this->cashBalance());
    }

    // F10-05
    public function test_correcting_a_direct_deposit_keeps_resident_balance_and_cash_consistent(): void
    {
        $this->post(self::BASE.'/setoran/langsung', ['house_id' => $this->house->id, 'amount' => 15000, 'date' => '2026-10-10', 'client_uuid' => (string) Str::uuid()]);
        $deposit = $this->inTenant(fn () => Contribution::query()->sole());
        $this->assertSame(-6500, $this->balance());
        $this->assertSame(15000, $this->cashBalance());

        $this->correct('setoran', $deposit->id, ['amount' => 10000, 'reason' => 'Uangnya ternyata 10 ribu'])->assertSessionHasNoErrors();

        $this->assertSame(10000, $this->inTenant(fn () => $deposit->fresh())->amount);
        $this->assertSame(-11500, $this->balance());
        $this->assertSame(10000, $this->cashBalance());
        $this->assertSame(10000, $this->inTenant(fn () => CashTransaction::query()->sole())->amount);
        $this->assertSame('direct_deposit.corrected', $this->inTenant(fn () => AuditLog::query()->sole())->action);

        // Setoran langsung tidak bisa dijadikan 0 lewat koreksi.
        $this->correct('setoran', $deposit->id, ['amount' => 0, 'reason' => 'Batal'])->assertSessionHasErrors('amount');
        $this->assertSame(10000, $this->cashBalance());
    }

    public function test_correcting_the_received_money_of_a_locked_session_updates_cash_and_difference(): void
    {
        [$session] = $this->lockedNight('2026-10-06', 48500);

        $this->correct('sesi', $session->id, ['amount' => 48000, 'reason' => 'Salah hitung, kurang 500'])->assertSessionHasNoErrors();

        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(48000, $session->received_amount);
        $this->assertSame(-500, $session->difference);
        $this->assertSame(48000, $this->cashBalance());
        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));

        // Menjadi 0: baris kas dihapus; kembali > 0: dibuat lagi (tetap satu baris per sesi).
        $this->correct('sesi', $session->id, ['amount' => 0, 'reason' => 'Uang belum diserahkan'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->cashBalance());
        $this->assertNull($this->inTenant(fn () => $session->fresh())->cash_transaction_id);

        $this->correct('sesi', $session->id, ['amount' => 48500, 'reason' => 'Uang sudah diterima'])->assertSessionHasNoErrors();
        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(0, $session->difference);
        $this->assertSame(48500, $this->cashBalance());
        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame($this->inTenant(fn () => CashTransaction::query()->sole())->id, $session->cash_transaction_id);
        $this->assertSame(3, $this->inTenant(fn () => AuditLog::query()->where('action', 'patrol_session.received_corrected')->count()));

        // Saldo penghuni tidak terpengaruh uang yang diterima bendahara.
        $this->assertSame(-21500 + 48500, $this->balance());
    }

    public function test_only_handed_over_sessions_can_be_corrected(): void
    {
        [$open, $openRecord] = $this->lockedNight('2026-10-12', 500, PatrolSessionStatus::Open);
        [$submitted, $submittedRecord] = $this->lockedNight('2026-10-11', 500, PatrolSessionStatus::Submitted);

        // Sesi masih berjalan: petugas sendiri yang mengubah.
        $this->correct('setoran', $openRecord->id, ['amount' => 1000, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->correct('sesi', $open->id, ['amount' => 1000, 'reason' => 'x'])->assertSessionHasErrors('amount');
        // Sudah diserahkan tetapi belum dicocokkan: catatan per rumah boleh dikoreksi, uang diterima belum ada.
        $this->correct('setoran', $submittedRecord->id, ['amount' => 1000, 'reason' => 'Salah ketik'])->assertSessionHasNoErrors();
        $this->correct('sesi', $submitted->id, ['amount' => 1000, 'reason' => 'x'])->assertSessionHasErrors('amount');

        $submitted = $this->inTenant(fn () => $submitted->fresh());
        $this->assertSame(1000, $submitted->recorded_total);
        $this->assertNull($submitted->difference);
        $this->assertSame(500, $this->inTenant(fn () => $openRecord->fresh())->amount);
    }

    // F10-06
    public function test_correction_in_a_closed_month_succeeds_and_marks_the_closing_as_revised(): void
    {
        [, $contribution] = $this->lockedNight('2026-09-15');
        $this->inTenant(function (): void {
            BookClosing::factory()->create(['month' => '2026-08', 'closed_by' => $this->treasurer->id]);
            BookClosing::factory()->create(['month' => '2026-09', 'closed_by' => $this->treasurer->id]);
        });

        $this->get(self::BASE.'/kas?bulan=2026-09')->assertInertia(fn (Assert $page) => $page->where('closed', true)->where('revised', false));

        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => 'Ralat setelah tutup buku'])->assertSessionHasNoErrors();

        $this->assertSame(1000, $this->inTenant(fn () => $contribution->fresh())->amount);
        $closings = $this->inTenant(fn () => BookClosing::query()->orderBy('month')->get());
        // Bulan sebelum tanggal data tidak tersentuh; bulan itu (dan sesudahnya) direvisi.
        $this->assertNull($closings[0]->revised_at);
        $this->assertTrue(now()->equalTo($closings[1]->revised_at));
        $this->assertTrue($closings[1]->isRevised());

        // Tab Kas memberi label "direvisi" pada bulan itu.
        $this->get(self::BASE.'/kas?bulan=2026-09')->assertInertia(fn (Assert $page) => $page->where('closed', true)->where('revised', true));
    }

    // F10-07
    public function test_correction_history_shows_on_the_resident_and_session_pages_and_cannot_be_altered(): void
    {
        [$session, $contribution] = $this->lockedNight();
        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => 'Petugas salah ketik']);
        $this->travel(1)->hours();
        $this->correct('setoran', $contribution->id, ['amount' => 2000, 'reason' => 'Ralat kedua']);
        $this->correct('sesi', $session->id, ['amount' => 2000, 'reason' => 'Uang ternyata 2.000']);

        $this->get(self::BASE."/warga/{$this->house->id}")->assertInertia(fn (Assert $page) => $page
            ->has('occupancy.corrections', 2)
            // Terbaru dulu.
            ->where('occupancy.corrections.0.action', 'contribution.corrected')
            ->where('occupancy.corrections.0.by', 'Bu Sari')
            ->where('occupancy.corrections.0.old.amount', 1000)
            ->where('occupancy.corrections.0.new.amount', 2000)
            ->where('occupancy.corrections.0.reason', 'Ralat kedua')
            ->where('occupancy.corrections.1.old.amount', 500)
            ->where('occupancy.corrections.1.old.house', 'A-07')
            ->where('occupancy.corrections.1.reason', 'Petugas salah ketik'));

        $this->get(self::BASE."/setoran/{$session->id}")->assertInertia(fn (Assert $page) => $page
            ->where('session.recorded_total', 2000)
            ->where('session.received_amount', 2000)
            ->where('session.difference', 0)
            ->where('blocks', [['block' => 'A', 'houses' => [['id' => $contribution->id, 'code' => 'A-07', 'resident' => 'Bu Rina', 'amount' => 2000]]]])
            ->has('corrections', 3)
            ->where('corrections.0.action', 'patrol_session.received_corrected')
            ->where('corrections.0.old.received_amount', 500)
            ->where('corrections.0.new.received_amount', 2000));

        // Jejak audit tidak bisa diubah atau dihapus, dan tidak ada rute untuk itu.
        $log = $this->inTenant(fn () => AuditLog::query()->first());

        foreach (['update' => fn () => $log->update(['reason' => 'Diubah']), 'delete' => fn () => $log->delete()] as $attempt) {
            try {
                $this->inTenant($attempt);
                $this->fail('Jejak audit seharusnya tidak bisa diubah atau dihapus.');
            } catch (LogicException) {
                // Sesuai harapan.
            }
        }

        foreach (['put', 'patch', 'delete'] as $method) {
            $status = $this->{$method}(self::BASE."/koreksi/setoran/{$contribution->id}", ['amount' => 1, 'reason' => 'x'])->getStatusCode();
            $this->assertSame(405, $status);
        }

        $this->assertSame(3, $this->logs());
        $this->assertSame('Petugas salah ketik', $this->inTenant(fn () => $log->fresh())->reason);
    }

    public function test_only_treasurers_of_this_tenant_can_correct(): void
    {
        [$session, $contribution] = $this->lockedNight();
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => Contribution::factory()->create());

        $this->correct('setoran', $foreign->id, ['amount' => 1, 'reason' => 'x'])->assertNotFound();

        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());

        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => 'x'])->assertForbidden();
        $this->correct('sesi', $session->id, ['amount' => 1000, 'reason' => 'x'])->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->correct('setoran', $contribution->id, ['amount' => 1000, 'reason' => 'x'])->assertRedirect('/griya-demo/login');

        $this->assertSame(500, $this->inTenant(fn () => $contribution->fresh())->amount);
        $this->assertSame(0, $this->logs());
    }
}
