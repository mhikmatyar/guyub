<?php

namespace Tests\Feature\Admin;

use App\Enums\CashKind;
use App\Enums\LoanStatus;
use App\Enums\Role;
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
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/griya-demo/admin/saldo-awal';

    private Tenant $tenant;

    private TenantContext $context;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-11-20 10:00:00');

        // Perumahan baru: tanggal mulai pakai belum diatur.
        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'go_live_date' => null]);
        $this->context = $this->app->make(TenantContext::class);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);

        $this->inTenant(function (): void {
            $type = DuesType::factory()->create();
            DuesRate::factory()->for($type, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-01-01']);
        });

        $this->actingAs($this->admin);
    }

    private function inTenant(callable $callback): mixed
    {
        // Muat ulang perumahan supaya tanggal mulai pakai terbaru ikut terbaca.
        return $this->context->run($this->tenant->fresh(), $callback);
    }

    private function occupancy(string $block, string $number, string $startsOn = '2026-10-01', array $attributes = []): Occupancy
    {
        return $this->inTenant(fn () => Occupancy::factory()
            ->for(House::factory()->create(['block' => $block, 'number' => $number]))
            ->between($startsOn)
            ->create($attributes));
    }

    private function setGoLive(mixed $date, ?string $reason = null)
    {
        return $this->from(self::PAGE)->put(self::PAGE.'/tanggal', ['go_live_date' => $date, 'reason' => $reason]);
    }

    private function setCash(mixed $amount, ?string $reason = null)
    {
        return $this->from(self::PAGE)->put(self::PAGE.'/kas', ['amount' => $amount, 'reason' => $reason]);
    }

    private function setOccupant(Occupancy $occupancy, mixed $amount, ?string $note = null, ?string $reason = null)
    {
        return $this->from(self::PAGE)->put(self::PAGE."/penghuni/{$occupancy->id}", ['amount' => $amount, 'note' => $note, 'reason' => $reason]);
    }

    private function addLoan(array $data = [])
    {
        return $this->from(self::PAGE)->post(self::PAGE.'/pinjaman', [
            'lender_name' => 'Kas Bapak-bapak',
            'purpose' => 'Pembangunan gapura',
            'purpose_category_id' => null,
            'principal' => 1500000,
            'borrowed_on' => '2026-08-01',
            'note' => null,
            ...$data,
        ]);
    }

    private function cashBalance(string $asOf = '2026-11-20'): int
    {
        return $this->inTenant(fn () => app(CashService::class)->balanceAsOf($asOf));
    }

    private function balance(Occupancy $occupancy, string $asOf): int
    {
        return $this->inTenant(fn () => app(BalanceService::class)->balance($occupancy->fresh(), $asOf)->balance);
    }

    /**
     * @return list<string>
     */
    private function auditActions(): array
    {
        return $this->inTenant(fn () => AuditLog::query()->orderBy('id')->pluck('action')->all());
    }

    // F18-01
    public function test_obligation_is_counted_from_the_go_live_date(): void
    {
        $occupancy = $this->occupancy('A', '01', '2026-10-01');

        // Belum diatur: belum ada kewajiban sama sekali.
        $this->assertSame(0, $this->balance($occupancy, '2026-11-20'));

        $this->setGoLive('2026-11-01')
            ->assertRedirect(self::PAGE)
            ->assertSessionHas('status', 'Tanggal mulai pakai tersimpan.');

        $this->assertSame('2026-11-01', $this->tenant->fresh()->go_live_date->toDateString());

        // Oktober tidak dihitung; 1–20 November = 20 hari × Rp 500.
        $this->assertSame(0, $this->balance($occupancy, '2026-10-31'));
        $this->assertSame(-500, $this->balance($occupancy, '2026-11-01'));
        $this->assertSame(-10000, $this->balance($occupancy, '2026-11-20'));

        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/OpeningBalance')
            ->where('goLiveDate', '2026-11-01')
            ->where('hasClosedMonths', false)
            ->where('cashOpening', null));
    }

    public function test_changing_the_go_live_date_needs_a_reason_and_is_audited(): void
    {
        $this->setGoLive('2026-11-01')->assertSessionHasNoErrors();
        $this->setCash(2000000)->assertSessionHasNoErrors();

        $this->setGoLive('2026-11-05')
            ->assertSessionHasErrors(['reason' => 'Tanggal mulai pakai sudah tersimpan. Tulis alasan perubahannya.']);
        $this->assertSame('2026-11-01', $this->tenant->fresh()->go_live_date->toDateString());

        $this->setGoLive('2026-11-05', 'Rapat warga menggeser tanggal')->assertSessionHasNoErrors();
        $this->assertSame('2026-11-05', $this->tenant->fresh()->go_live_date->toDateString());

        // Baris pembuka kas ikut pindah tanggal.
        $this->assertSame('2026-11-05', $this->inTenant(fn () => CashTransaction::query()->sole()->date->toDateString()));

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'tenant.go_live_date_changed')->orderByDesc('id')->first());
        $this->assertSame(['go_live_date' => '2026-11-01'], $log->old_values);
        $this->assertSame(['go_live_date' => '2026-11-05'], $log->new_values);
        $this->assertSame('Rapat warga menggeser tanggal', $log->reason);
        $this->assertSame($this->admin->id, $log->actor_id);

        // Menyimpan tanggal yang sama tidak butuh alasan dan tidak menambah jejak.
        $count = count($this->auditActions());
        $this->setGoLive('2026-11-05')->assertSessionHasNoErrors();
        $this->assertCount($count, $this->auditActions());
    }

    public function test_go_live_date_cannot_move_past_existing_records_or_change_after_a_closed_month(): void
    {
        $this->setGoLive('2026-11-01')->assertSessionHasNoErrors();
        $occupancy = $this->occupancy('A', '01');
        $this->inTenant(fn () => Contribution::factory()->forOccupancy($occupancy)->for(DuesType::jimpitan(), 'duesType')->create(['date' => '2026-11-03', 'amount' => 500]));

        $this->setGoLive('2026-11-04', 'Geser')
            ->assertSessionHasErrors(['go_live_date' => 'Sudah ada catatan setoran atau kas tanggal 03/11/2026. Tanggal mulai pakai tidak boleh sesudahnya.']);
        $this->setGoLive('2026-11-03', 'Geser')->assertSessionHasNoErrors();

        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-11']));

        $this->setGoLive('2026-11-02', 'Geser lagi')->assertSessionHasErrors('go_live_date');
        $this->assertSame('2026-11-03', $this->tenant->fresh()->go_live_date->toDateString());
        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page->where('hasClosedMonths', true));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidDates(): array
    {
        return ['kosong' => [''], 'format lain' => ['01/11/2026'], 'tidak ada' => ['2026-02-31'], 'teks' => ['besok']];
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_go_live_date_is_rejected(mixed $date): void
    {
        $this->setGoLive($date)->assertRedirect(self::PAGE)->assertSessionHasErrors('go_live_date');

        $this->assertNull($this->tenant->fresh()->go_live_date);
    }

    // F18-02
    public function test_opening_cash_becomes_one_opening_row_in_the_cash_book(): void
    {
        $this->setCash(2000000)->assertSessionHasErrors(['amount' => 'Atur tanggal mulai pakai dulu.']);

        $this->setGoLive('2026-11-01');
        $this->setCash(2000000)
            ->assertRedirect(self::PAGE)
            ->assertSessionHas('status', 'Saldo kas awal tersimpan.');

        $row = $this->inTenant(fn () => CashTransaction::query()->sole());

        $this->assertSame(CashKind::OpeningBalance, $row->kind);
        $this->assertSame('in', $row->direction->value);
        $this->assertSame(2000000, $row->amount);
        $this->assertSame('2026-11-01', $row->date->toDateString());
        $this->assertSame($this->admin->id, $row->recorded_by);
        $this->assertSame($this->tenant->id, $row->tenant_id);

        $this->assertSame(2000000, $this->cashBalance());
        $this->assertSame(0, $this->cashBalance('2026-10-31'));
        $this->assertContains('opening_balance.cash_set', $this->auditActions());

        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page->where('cashOpening', 2000000));
    }

    // F18-03
    public function test_saving_opening_cash_twice_does_not_create_a_second_row(): void
    {
        $this->setGoLive('2026-11-01');
        $this->setCash(2000000)->assertSessionHasNoErrors();
        $this->setCash(2000000)->assertSessionHasNoErrors();
        $this->setCash('2000000')->assertSessionHasNoErrors();

        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame(2000000, $this->cashBalance());
        $this->assertSame(1, count(array_keys($this->auditActions(), 'opening_balance.cash_set', true)));
    }

    // F18-07
    public function test_changing_opening_cash_needs_a_reason_is_audited_and_marks_closed_months_revised(): void
    {
        $this->setGoLive('2026-11-01');
        $this->setCash(2000000);
        $closing = $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-11']));

        $this->setCash(2500000)
            ->assertSessionHasErrors(['reason' => 'Saldo kas awal sudah tersimpan. Tulis alasan perubahannya.']);
        $this->assertSame(2000000, $this->cashBalance());
        $this->assertNull($closing->fresh()->revised_at);

        $this->setCash(2500000, 'Salah hitung uang receh')->assertSessionHasNoErrors();

        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame(2500000, $this->cashBalance());
        $this->assertNotNull($closing->fresh()->revised_at);

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'opening_balance.cash_changed')->sole());
        $this->assertSame(['amount' => 2000000], $log->old_values);
        $this->assertSame(['amount' => 2500000], $log->new_values);
        $this->assertSame('Salah hitung uang receh', $log->reason);

        // Mengosongkan saldo awal = menghapus baris pembuka, tetap dengan alasan dan jejak.
        $this->setCash(0, 'Ternyata kas mulai dari nol')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame(0, $this->cashBalance());
        $this->assertSame(2, $this->inTenant(fn () => AuditLog::query()->where('action', 'opening_balance.cash_changed')->count()));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidAmounts(): array
    {
        return ['kosong' => [''], 'negatif' => [-1], 'pecahan' => ['1500.50'], 'teks' => ['dua juta'], 'berformat' => ['2.000.000'], 'terlalu besar' => [100000000001]];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_opening_cash_is_rejected(mixed $amount): void
    {
        $this->setGoLive('2026-11-01');

        $this->setCash($amount)->assertRedirect(self::PAGE)->assertSessionHasErrors('amount');

        $this->assertSame(0, $this->inTenant(fn () => CashTransaction::query()->count()));
    }

    // F18-04
    public function test_every_occupant_starts_from_zero_by_default(): void
    {
        $first = $this->occupancy('A', '01');
        $second = $this->occupancy('A', '02');
        $this->occupancy('A', '03', '2026-09-01', ['ends_on' => '2026-10-15']);
        $this->setGoLive('2026-11-01');

        $this->assertSame(0, $this->inTenant(fn () => Occupancy::query()->where('opening_balance', '!=', 0)->count()));
        // Sehari sebelum mulai pakai belum ada kewajiban: saldo semua penghuni 0.
        $this->assertSame(0, $this->balance($first, '2026-10-31'));
        $this->assertSame(0, $this->balance($second, '2026-10-31'));

        // Hanya penghuni yang masih menghuni yang ditawarkan; semuanya tanpa saldo awal.
        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page
            ->has('occupants', 2)
            ->where('occupants.0.house_code', 'A-01')
            ->where('occupants.0.opening_balance', 0)
            ->where('occupants.0.opening_note', null)
            ->where('occupants.1.house_code', 'A-02'));
    }

    // F18-05
    public function test_opening_balance_of_an_occupant_changes_their_balance_but_not_the_cash(): void
    {
        $this->setGoLive('2026-11-01');
        $this->setCash(2000000);
        $deposit = $this->occupancy('A', '01');
        $arrears = $this->occupancy('A', '02');
        $untouched = $this->occupancy('A', '03');

        $this->setOccupant($deposit, 10000, 'Titip uang jimpitan November')
            ->assertRedirect(self::PAGE)
            ->assertSessionHas('status');
        $this->setOccupant($arrears, -5000, 'Disepakati menunggak di rapat warga')->assertSessionHasNoErrors();

        // 20 hari × Rp 500 = Rp 10.000 kewajiban per 20/11.
        $this->assertSame(0, $this->balance($deposit, '2026-11-20'));
        $this->assertSame(-15000, $this->balance($arrears, '2026-11-20'));
        $this->assertSame(-10000, $this->balance($untouched, '2026-11-20'));
        $this->assertSame(10000, $this->balance($deposit, '2026-10-31'));
        $this->assertSame('Titip uang jimpitan November', $deposit->fresh()->opening_note);

        $this->assertSame(2000000, $this->cashBalance());
        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'opening_balance.occupancy_changed')->orderBy('id')->first());
        $this->assertSame(0, $log->old_values['opening_balance']);
        $this->assertSame(10000, $log->new_values['opening_balance']);

        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page
            ->has('occupants', 3)
            ->where('occupants.0.opening_balance', 10000)
            ->where('occupants.1.opening_balance', -5000)
            ->where('occupants.1.opening_note', 'Disepakati menunggak di rapat warga')
            ->where('occupants.2.opening_balance', 0));
    }

    // F18-06
    public function test_non_zero_opening_balance_without_a_note_is_rejected(): void
    {
        $occupancy = $this->occupancy('A', '01');

        foreach ([[10000, null], [-5000, ''], [10000, '   ']] as [$amount, $note]) {
            $this->setOccupant($occupancy, $amount, $note)
                ->assertRedirect(self::PAGE)
                ->assertSessionHasErrors(['note' => 'Keterangan wajib diisi bila saldo awal bukan 0.']);
        }

        $this->assertSame(0, $occupancy->fresh()->opening_balance);
        $this->assertSame([], $this->auditActions());
    }

    // F18-07
    public function test_changing_an_occupants_opening_balance_needs_a_reason_and_is_audited(): void
    {
        $occupancy = $this->occupancy('A', '01');
        $closing = $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-10']));
        $this->setOccupant($occupancy, 10000, 'Titip uang')->assertSessionHasNoErrors();
        $this->inTenant(fn () => $closing->update(['revised_at' => null]));

        $this->setOccupant($occupancy, 20000, 'Titip uang')
            ->assertSessionHasErrors(['reason' => 'Saldo awal penghuni ini sudah tersimpan. Tulis alasan perubahannya.']);
        $this->assertSame(10000, $occupancy->fresh()->opening_balance);

        $this->setOccupant($occupancy, 20000, 'Titip uang', 'Salah ketik nominal')->assertSessionHasNoErrors();
        $this->assertSame(20000, $occupancy->fresh()->opening_balance);
        $this->assertNotNull($closing->fresh()->revised_at);

        $log = $this->inTenant(fn () => AuditLog::query()->orderByDesc('id')->first());
        $this->assertSame('opening_balance.occupancy_changed', $log->action);
        $this->assertSame(10000, $log->old_values['opening_balance']);
        $this->assertSame(20000, $log->new_values['opening_balance']);
        $this->assertSame('Salah ketik nominal', $log->reason);
        $this->assertSame($occupancy->id, $log->subject_id);

        // Kembali ke 0 juga perubahan: perlu alasan, keterangan ikut dikosongkan.
        $this->setOccupant($occupancy, 0)->assertSessionHasErrors('reason');
        $this->setOccupant($occupancy, 0, 'diabaikan', 'Ternyata tidak titip')->assertSessionHasNoErrors();
        $this->assertSame(0, $occupancy->fresh()->opening_balance);
        $this->assertNull($occupancy->fresh()->opening_note);

        // Menyimpan nilai yang sama tidak menambah jejak.
        $count = count($this->auditActions());
        $this->setOccupant($occupancy, 0)->assertSessionHasNoErrors();
        $this->assertCount($count, $this->auditActions());
    }

    #[DataProvider('invalidOccupantAmounts')]
    public function test_invalid_occupant_amount_is_rejected(mixed $amount): void
    {
        $occupancy = $this->occupancy('A', '01');

        $this->setOccupant($occupancy, $amount, 'Keterangan')->assertSessionHasErrors('amount');

        $this->assertSame(0, $occupancy->fresh()->opening_balance);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidOccupantAmounts(): array
    {
        return ['kosong' => [''], 'pecahan' => ['10.5'], 'teks' => ['sepuluh ribu']];
    }

    // F18-08
    public function test_running_loan_is_recorded_as_debt_without_touching_the_cash(): void
    {
        $this->setGoLive('2026-11-01');
        $this->setCash(2000000);
        $category = $this->inTenant(fn () => ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']));

        $this->addLoan(['purpose_category_id' => $category->id, 'note' => 'Sisa utang gapura'])
            ->assertRedirect(self::PAGE)
            ->assertSessionHas('status', 'Pinjaman ke Kas Bapak-bapak tercatat sebagai utang berjalan.');

        $loan = $this->inTenant(fn () => Loan::query()->sole());

        $this->assertSame(1500000, $loan->principal);
        $this->assertFalse($loan->disbursed_to_cash);
        $this->assertSame(LoanStatus::Active, $loan->status);
        $this->assertSame('2026-08-01', $loan->borrowed_on->toDateString());
        $this->assertSame($category->id, $loan->purpose_category_id);
        $this->assertSame($this->tenant->id, $loan->tenant_id);

        // Tidak ada transaksi kas baru; saldo kas tetap.
        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame(2000000, $this->cashBalance());
        $this->assertContains('loan.recorded', $this->auditActions());

        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page
            ->has('loans', 1)
            ->where('loans.0.lender_name', 'Kas Bapak-bapak')
            ->where('loans.0.category', 'Pembangunan fasum')
            ->where('loans.0.principal', 1500000)
            ->where('loans.0.remaining', 1500000)
            ->where('loans.0.status', 'active')
            ->where('categories.0.name', 'Pembangunan fasum'));
    }

    public function test_remaining_debt_goes_down_with_repayments(): void
    {
        $this->addLoan()->assertSessionHasNoErrors();
        $loan = $this->inTenant(fn () => Loan::query()->sole());

        $this->inTenant(fn () => CashTransaction::factory()->create([
            'direction' => 'out', 'kind' => CashKind::LoanRepayment, 'amount' => 500000, 'loan_id' => $loan->id, 'description' => 'Cicilan',
        ]));

        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page->where('loans.0.remaining', 1000000));
    }

    public function test_the_same_loan_is_not_recorded_twice(): void
    {
        $this->addLoan()->assertSessionHasNoErrors();
        $this->addLoan()->assertSessionHasErrors(['lender_name' => 'Pinjaman yang sama persis sudah tercatat.']);
        $this->addLoan(['principal' => 700000])->assertSessionHasNoErrors();

        $this->assertSame(2, $this->inTenant(fn () => Loan::query()->count()));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidLoans(): array
    {
        return [
            'tanpa pemberi' => [['lender_name' => ''], 'lender_name'],
            'tanpa keperluan' => [['purpose' => ''], 'purpose'],
            'tanpa jumlah' => [['principal' => ''], 'principal'],
            'jumlah 0' => [['principal' => 0], 'principal'],
            'jumlah negatif' => [['principal' => -1000], 'principal'],
            'jumlah pecahan' => [['principal' => '1500.5'], 'principal'],
            'tanpa tanggal' => [['borrowed_on' => ''], 'borrowed_on'],
            'tanggal besok' => [['borrowed_on' => '2026-11-21'], 'borrowed_on'],
            'kategori tidak ada' => [['purpose_category_id' => 999999], 'purpose_category_id'],
        ];
    }

    #[DataProvider('invalidLoans')]
    public function test_invalid_loan_is_rejected(array $data, string $field): void
    {
        $this->addLoan($data)->assertRedirect(self::PAGE)->assertSessionHasErrors($field);

        $this->assertSame(0, $this->inTenant(fn () => Loan::query()->count()));
    }

    public function test_data_of_another_housing_estate_is_neither_shown_nor_changed(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain', 'go_live_date' => '2026-09-01']);
        [$otherOccupancy, $otherCategory] = $this->context->run($other, function (): array {
            CashTransaction::factory()->openingBalance(9000000)->create(['date' => '2026-09-01']);
            Loan::factory()->create();

            return [Occupancy::factory()->create(['opening_balance' => 7000, 'opening_note' => 'Punya tetangga']), ExpenseCategory::factory()->create()];
        });

        $this->get(self::PAGE)->assertInertia(fn (Assert $page) => $page
            ->where('goLiveDate', null)
            ->where('cashOpening', null)
            ->where('occupants', [])
            ->where('loans', [])
            ->where('categories', []));

        $this->setOccupant($otherOccupancy, 0, null, 'Coba-coba')->assertNotFound();
        $this->addLoan(['purpose_category_id' => $otherCategory->id])->assertSessionHasErrors('purpose_category_id');

        $this->setGoLive('2026-11-01');
        $this->setCash(1000000);

        $this->assertSame('2026-09-01', $other->fresh()->go_live_date->toDateString());
        $this->assertSame(9000000, $this->context->run($other, fn () => app(CashService::class)->balanceAsOf('2026-11-20')));
        $this->assertSame(7000, $this->context->run($other, fn () => $otherOccupancy->fresh()->opening_balance));
    }

    public function test_only_admins_can_manage_opening_balances(): void
    {
        $occupancy = $this->occupancy('A', '01');

        $attempts = fn () => [
            $this->get(self::PAGE),
            $this->setGoLive('2026-11-01'),
            $this->setCash(2000000),
            $this->setOccupant($occupancy, 10000, 'Titip'),
            $this->addLoan(),
        ];

        auth('web')->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        foreach ($attempts() as $response) {
            $response->assertForbidden();
        }

        auth('web')->logout();
        $this->flushSession();

        foreach ($attempts() as $response) {
            $response->assertRedirect('/griya-demo/login');
        }

        $this->assertNull($this->tenant->fresh()->go_live_date);
        $this->assertSame(0, $this->inTenant(fn () => CashTransaction::query()->count() + Loan::query()->count()));
        $this->assertSame(0, $occupancy->fresh()->opening_balance);
    }
}
