<?php

namespace Tests\Feature\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashTest extends TestCase
{
    use RefreshDatabase;

    private const CASH = '/griya-demo/bendahara/kas';

    private const EXPENSE = '/griya-demo/bendahara/kas/pengeluaran';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private ExpenseCategory $fasum;

    private ExpenseCategory $konsumsi;

    private ExpenseCategory $inactive;

    private ExpenseCategory $loanRepayment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake();
        $this->travelTo(now()->parse('2026-10-13 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-09-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $this->inTenant(function (): void {
            $this->fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum', 'sort' => 1]);
            $this->loanRepayment = ExpenseCategory::factory()->create(['name' => ExpenseCategory::LOAN_REPAYMENT, 'sort' => 2]);
            $this->konsumsi = ExpenseCategory::factory()->create(['name' => 'Konsumsi ronda', 'sort' => 3]);
            $this->inactive = ExpenseCategory::factory()->create(['name' => 'Kategori lama', 'sort' => 4, 'is_active' => false]);

            CashTransaction::factory()->create(['date' => '2026-09-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 2000000, 'description' => 'Saldo awal']);
            CashTransaction::factory()->create(['date' => '2026-10-05', 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => 500000, 'description' => 'Jimpitan Kelompok 1']);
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
    private function expense(array $overrides = []): TestResponse
    {
        return $this->from(self::EXPENSE)->post(self::EXPENSE, [
            'expense_category_id' => $this->fasum->id,
            'amount' => 250000,
            'date' => '2026-10-12',
            'description' => 'Cat pagar pos ronda',
            'client_uuid' => (string) Str::uuid(),
            ...$overrides,
        ]);
    }

    /**
     * File sungguhan di disk dengan nama dan tipe yang diaku browser berbeda dari isinya.
     */
    private function disguised(string $name, string $content, string $claimedType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'nota');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $claimedType, null, true);
    }

    private function cashBalance(): int
    {
        return $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31'));
    }

    private function expenses(): int
    {
        return $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->count());
    }

    // F16-03
    public function test_expense_is_recorded_and_lowers_the_cash_balance(): void
    {
        $this->assertSame(2500000, $this->cashBalance());

        $this->expense(['description' => '  Cat pagar pos ronda  '])
            ->assertRedirect(self::CASH.'?bulan=2026-10')
            ->assertSessionHas('status', 'Pengeluaran Rp 250.000 (Pembangunan fasum) tercatat.');

        $this->assertSame(2250000, $this->cashBalance());

        $expense = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->sole());
        $this->assertSame(CashDirection::Out, $expense->direction);
        $this->assertSame(250000, $expense->amount);
        $this->assertSame('2026-10-12', $expense->date->toDateString());
        $this->assertSame($this->fasum->id, $expense->expense_category_id);
        $this->assertSame('Cat pagar pos ronda', $expense->description);
        $this->assertNull($expense->receipt_path);
        $this->assertSame($this->treasurer->id, $expense->recorded_by);
    }

    // F16-04
    public function test_required_fields_and_invalid_amounts_are_rejected(): void
    {
        $this->expense(['expense_category_id' => null])->assertSessionHasErrors('expense_category_id');
        $this->expense(['expense_category_id' => 'fasum'])->assertSessionHasErrors('expense_category_id');
        $this->expense(['expense_category_id' => 999999])->assertNotFound();

        foreach ([null, '', 0, -1000, 2500.5, '250.000', 'banyak', 1000000001] as $amount) {
            $this->expense(['amount' => $amount])->assertSessionHasErrors('amount');
        }

        foreach ([null, '', '   ', str_repeat('a', 151)] as $description) {
            $this->expense(['description' => $description])->assertSessionHasErrors('description');
        }

        $this->expense(['client_uuid' => 'bukan-uuid'])->assertSessionHasErrors('client_uuid');

        $this->assertSame(0, $this->expenses());
        $this->assertSame(2500000, $this->cashBalance());
    }

    public function test_date_must_be_open(): void
    {
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-09', 'closed_by' => $this->treasurer->id]));

        // Masa depan, sebelum mulai pakai, format salah, dan bulan yang sudah tutup buku.
        foreach (['2026-10-14', '2026-08-31', '12/10/2026', null] as $date) {
            $this->expense(['date' => $date])->assertSessionHasErrors('date');
        }

        $this->expense(['date' => '2026-09-30'])->assertSessionHasErrors('date');
        $this->assertStringContainsString('koreksi', session('errors')->first('date'));
        $this->assertSame(0, $this->expenses());

        $this->expense(['date' => '2026-10-13'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->expenses());
    }

    // F16-05, SEC-05
    public function test_receipt_photo_is_stored_privately_under_a_random_name_and_viewable_by_the_treasurer(): void
    {
        $this->expense(['receipt' => UploadedFile::fake()->image('nota toko bangunan.JPG', 800, 600)])->assertSessionHasNoErrors();
        $this->expense(['receipt' => UploadedFile::fake()->image('nota.png', 300, 300)])->assertSessionHasNoErrors();

        [$jpg, $png] = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->orderBy('id')->get()->all());

        foreach ([[$jpg, 'jpg'], [$png, 'png']] as [$expense, $extension]) {
            // Folder per perumahan, nama acak 40 karakter, ekstensi dari isi file; bukan nama asli.
            $this->assertMatchesRegularExpression("#^tenants/{$this->tenant->id}/receipts/[A-Za-z0-9]{40}\\.{$extension}$#", $expense->receipt_path);
            Storage::assertExists($expense->receipt_path);
        }

        $this->assertStringNotContainsString('nota', $jpg->receipt_path);
        // Disk privat: tidak ada di folder publik.
        $this->assertFileDoesNotExist(public_path($jpg->receipt_path));

        $this->get(self::CASH."/{$jpg->id}/nota")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(self::CASH.'?bulan=2026-10')->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.receipt_url', fn (string $url) => str_ends_with($url, self::CASH."/{$png->id}/nota"))
            ->where('entries.2.receipt_url', null));

        // Transaksi tanpa nota dan nota perumahan lain: 404.
        $deposit = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::PatrolDeposit)->sole());
        $this->get(self::CASH."/{$deposit->id}/nota")->assertNotFound();

        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => CashTransaction::factory()->create(['receipt_path' => $jpg->receipt_path]));
        $this->get(self::CASH."/{$foreign->id}/nota")->assertNotFound();
    }

    // F16-06, SEC-05
    public function test_invalid_receipt_files_are_rejected(): void
    {
        $files = [
            UploadedFile::fake()->create('nota.exe', 100, 'application/x-msdownload'),
            // Program yang menyamar sebagai gambar: isi file ikut diperiksa, bukan hanya namanya.
            $this->disguised('nota.jpg', "MZ\x90\x00\x03 bukan gambar", 'image/jpeg'),
            $this->disguised('nota.png', '<?php echo 1; ?>', 'image/png'),
            UploadedFile::fake()->createWithContent('nota.php', '<?php echo 1;'),
            UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->image('nota.gif'),
            // Terlalu besar (> 2 MB).
            UploadedFile::fake()->image('nota.jpg')->size(2049),
        ];

        foreach ($files as $index => $file) {
            $response = $this->expense(['receipt' => $file]);
            $this->assertSame(0, $this->expenses(), "File ke-{$index} ({$file->getClientOriginalName()}) seharusnya ditolak.");
            $response->assertSessionHasErrors('receipt');
        }

        $this->assertSame(0, $this->expenses());
        $this->assertSame([], Storage::allFiles());
    }

    // F16-07
    public function test_double_submit_creates_only_one_expense(): void
    {
        $uuid = (string) Str::uuid();

        $this->expense(['client_uuid' => $uuid, 'receipt' => UploadedFile::fake()->image('nota.jpg')])->assertSessionHasNoErrors();
        $this->expense(['client_uuid' => $uuid, 'receipt' => UploadedFile::fake()->image('nota.jpg')])->assertSessionHasNoErrors()->assertRedirect(self::CASH.'?bulan=2026-10');

        $this->assertSame(1, $this->expenses());
        $this->assertSame(2250000, $this->cashBalance());
        // Kiriman kedua tidak meninggalkan file nota yatim.
        $this->assertCount(1, Storage::allFiles());
    }

    // F16-08
    public function test_inactive_and_loan_repayment_categories_are_not_offered_and_rejected(): void
    {
        $this->get(self::EXPENSE)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Cash/Expense')
            ->where('today', '2026-10-13')
            ->where('minDate', '2026-09-01')
            ->where('categories', [
                ['id' => $this->fasum->id, 'name' => 'Pembangunan fasum'],
                ['id' => $this->konsumsi->id, 'name' => 'Konsumsi ronda'],
            ]));

        $this->expense(['expense_category_id' => $this->inactive->id])->assertSessionHasErrors('expense_category_id');
        // Cicilan pinjaman dicatat lewat menu pinjaman, bukan pengeluaran biasa.
        $this->expense(['expense_category_id' => $this->loanRepayment->id])->assertSessionHasErrors('expense_category_id');

        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => ExpenseCategory::factory()->create());
        $this->expense(['expense_category_id' => $foreign->id])->assertNotFound();

        $this->assertSame(0, $this->expenses());
    }

    // F16-09
    public function test_recorded_expense_cannot_be_changed_or_deleted_through_ordinary_endpoints(): void
    {
        $this->expense();
        $expense = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->sole());

        foreach (['put', 'patch', 'delete', 'post'] as $method) {
            foreach ([self::CASH."/{$expense->id}", self::EXPENSE."/{$expense->id}", self::CASH."/{$expense->id}/nota"] as $url) {
                $status = $this->{$method}($url, ['amount' => 1, 'description' => 'Diubah'])->getStatusCode();
                $this->assertContains($status, [404, 405], "{$method} {$url} menjawab {$status}");
            }
        }

        $fresh = $this->inTenant(fn () => $expense->fresh());
        $this->assertSame(250000, $fresh->amount);
        $this->assertSame('Cat pagar pos ronda', $fresh->description);
        $this->assertSame(2250000, $this->cashBalance());
    }

    public function test_cash_tab_shows_the_month_with_summary_entries_and_usage(): void
    {
        $this->expense(['amount' => 80000, 'date' => '2026-10-10']);
        $this->expense(['amount' => 15000, 'date' => '2026-10-11', 'expense_category_id' => $this->konsumsi->id, 'description' => 'Kopi dan gorengan']);
        $this->expense(['amount' => 5000, 'date' => '2026-10-12', 'expense_category_id' => $this->konsumsi->id, 'description' => 'Gula']);
        $this->inTenant(function (): void {
            PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-10-08']);
            // Semua malam lain sampai kemarin punya sesi, kecuali 9 Okt (terlewat).
            foreach (range(1, 12) as $day) {
                if (! in_array($day, [8, 9], true)) {
                    PatrolSession::factory()->create(['date' => sprintf('2026-10-%02d', $day)]);
                }
            }
            foreach (range(1, 30) as $day) {
                PatrolSession::factory()->create(['date' => sprintf('2026-09-%02d', $day)]);
            }
        });

        $this->get(self::CASH)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Cash/Index')
            ->where('month', '2026-10')
            ->where('months', ['2026-10', '2026-09'])
            ->where('closed', false)
            ->where('summary', ['opening' => 2000000, 'in' => 500000, 'out' => 100000, 'closing' => 2400000])
            ->has('entries', 6)
            // Terbaru dulu.
            ->where('entries.0.date', '2026-10-12')
            ->where('entries.0.title', 'Konsumsi ronda · Gula')
            ->where('entries.0.amount', -5000)
            ->where('entries.2.title', 'Pembangunan fasum · Cat pagar pos ronda')
            ->where('entries.3.date', '2026-10-09')
            ->where('entries.3.title', 'Tidak ada setoran')
            ->where('entries.3.amount', null)
            ->where('entries.3.night', false)
            ->where('entries.4.date', '2026-10-08')
            ->where('entries.4.night', 'Hujan deras')
            ->where('entries.5.title', 'Jimpitan Kelompok 1')
            ->where('entries.5.amount', 500000)
            ->where('usage', [
                ['name' => 'Pembangunan fasum', 'amount' => 80000, 'percent' => 80],
                ['name' => 'Konsumsi ronda', 'amount' => 20000, 'percent' => 20],
            ]));

        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-09', 'closed_by' => $this->treasurer->id]));

        $this->get(self::CASH.'?bulan=2026-09')->assertInertia(fn (Assert $page) => $page
            ->where('month', '2026-09')
            ->where('closed', true)
            ->where('summary', ['opening' => 0, 'in' => 2000000, 'out' => 0, 'closing' => 2000000])
            ->has('entries', 1)
            ->where('usage', []));

        // Bulan di luar pilihan (atau ngawur) kembali ke bulan ini.
        foreach (['2026-08', '2027-01', 'ngawur'] as $month) {
            $this->get(self::CASH.'?bulan='.$month)->assertInertia(fn (Assert $page) => $page->where('month', '2026-10'));
        }
    }

    public function test_only_treasurers_can_open_the_cash_tab_or_record_expenses(): void
    {
        $this->expense(['receipt' => UploadedFile::fake()->image('nota.jpg')]);
        $expense = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->sole());

        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());

        $this->get(self::CASH)->assertForbidden();
        $this->get(self::EXPENSE)->assertForbidden();
        $this->expense()->assertForbidden();
        $this->get(self::CASH."/{$expense->id}/nota")->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get(self::CASH)->assertRedirect('/griya-demo/login');
        $this->expense()->assertRedirect('/griya-demo/login');
        $this->get(self::CASH."/{$expense->id}/nota")->assertRedirect('/griya-demo/login');

        $this->assertSame(1, $this->expenses());
    }
}
