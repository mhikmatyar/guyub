<?php

namespace Tests\Feature\Report;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookClosingService;
use App\Support\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ReportExcelTest extends TestCase
{
    use RefreshDatabase;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Asri', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);
        User::factory()->forTenant($this->tenant)->create(['name' => 'Pak Admin']);

        $this->inTenant(function (): void {
            $jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);
            $fasum = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
            $rina = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => '07']))->between('2026-11-01')->create(['resident_name' => 'Bu Rina']);
            Occupancy::factory()->for(House::factory()->create(['block' => 'B', 'number' => '01']))->between('2026-11-01')->create(['resident_name' => 'Pak Telat']);
            Contribution::factory()->forOccupancy($rina)->for($jimpitan, 'duesType')->create(['date' => '2026-11-03', 'amount' => 20000]);

            CashTransaction::factory()->create(['date' => '2026-11-01', 'direction' => CashDirection::In, 'kind' => CashKind::OpeningBalance, 'amount' => 1250000, 'description' => 'Saldo awal kas']);
            CashTransaction::factory()->create(['date' => '2026-11-03', 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => 48500, 'description' => 'Jimpitan Kelompok 1']);
            CashTransaction::factory()->create(['date' => '2026-11-08', 'direction' => CashDirection::Out, 'kind' => CashKind::Expense, 'amount' => 80000, 'description' => 'Cat pagar & kuas', 'expense_category_id' => $fasum->id]);
            Loan::factory()->create(['principal' => 1500000, 'borrowed_on' => '2026-11-01']);
            PatrolSession::factory()->noSession('Hujan deras')->create(['date' => '2026-11-12']);
            PolicyNote::query()->create(['body' => '±80% jimpitan untuk fasum sesuai rapat warga.', 'effective_from' => '2026-11-01']);
        });

        $this->actingAs($this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * Unduh berkas Excel dan baca kembali isinya: nama lembar => daftar baris (nilai sel apa adanya).
     *
     * @return array<string, list<list<mixed>>>
     */
    private function workbook(string $url, ?string $filename = null): array
    {
        $response = $this->get($url);
        $response->assertOk()->assertHeader('Content-Type', self::XLSX);

        if ($filename !== null) {
            $this->assertStringContainsString("attachment; filename={$filename}", $response->headers->get('Content-Disposition'));
        }

        return $this->read($response);
    }

    /**
     * @return array<string, list<list<mixed>>>
     */
    private function read(TestResponse $response): array
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            $sheets[$sheet->getName()] = $rows;
        }

        $reader->close();
        @unlink($path);

        return $sheets;
    }

    /**
     * Baris pertama yang kolom $column-nya berisi $label.
     *
     * @param  list<list<mixed>>  $rows
     * @return list<mixed>
     */
    private function rowWith(array $rows, string $label, int $column = 0): array
    {
        foreach ($rows as $row) {
            if (($row[$column] ?? null) === $label) {
                return $row;
            }
        }

        $this->fail("Baris \"{$label}\" tidak ada di lembar.");
    }

    /**
     * @return array<string, mixed>
     */
    private function screen(string $url): array
    {
        return $this->get($url)->viewData('page')['props']['report'];
    }

    // F09-15
    public function test_cash_report_downloads_as_excel_with_numeric_cells_matching_the_screen(): void
    {
        $screen = $this->screen('/griya-demo/laporan/kas/2026-11');
        $book = $this->workbook('/griya-demo/laporan/kas/2026-11/excel', 'laporan-kas-2026-11-griya-demo.xlsx');

        $this->assertSame(['Buku kas', 'Ringkasan'], array_keys($book));
        $ledger = $book['Buku kas'];

        $this->assertSame('Griya Asri', $ledger[0][0]);
        $this->assertSame('Laporan Kas Jimpitan', $ledger[1][0]);
        $this->assertSame('November 2026', $ledger[2][0]);
        $this->assertSame('Belum tutup buku', $ledger[3][0]);
        $this->assertSame(['Tanggal', 'Keterangan', 'Masuk', 'Keluar', 'Saldo'], $this->rowWith($ledger, 'Tanggal'));

        $opening = $this->rowWith($ledger, 'Saldo awal', 1);
        $this->assertInstanceOf(DateTimeInterface::class, $opening[0]);
        $this->assertSame('2026-11-01', $opening[0]->format('Y-m-d'));
        $this->assertSame($screen['opening_balance'], $opening[4]);

        // Setiap baris di layar ada di lembar dengan angka yang sama, bertipe angka (bukan teks "48.500").
        $body = array_slice($ledger, array_search($opening, $ledger, true) + 1);
        $this->assertCount(count($screen['rows']) + 1, $body);

        foreach ($screen['rows'] as $index => $row) {
            $line = $body[$index];
            $this->assertSame($row['date'], $line[0]->format('Y-m-d'));
            $this->assertSame($row['description'], $line[1]);

            foreach (['in' => 2, 'out' => 3] as $column => $index) {
                if ($row[$column] > 0) {
                    $this->assertIsInt($line[$index]);
                    $this->assertSame($row[$column], $line[$index], "{$row['description']} {$column}");
                } else {
                    $this->assertSame('', (string) ($line[$index] ?? ''));
                }
            }

            if ($row['balance'] !== null) {
                $this->assertSame($row['balance'], $line[4]);
            }
        }

        $this->assertSame(48500, $this->rowWith($ledger, 'Jimpitan Kelompok 1', 1)[2]);
        $this->assertSame(80000, $this->rowWith($ledger, 'Pembangunan fasum: Cat pagar & kuas', 1)[3]);
        $this->rowWith($ledger, 'Tidak ada setoran — Hujan deras', 1);

        // Total sama dengan layar.
        $total = $this->rowWith($ledger, 'Total', 1);
        $this->assertSame([$screen['summary']['in'], $screen['summary']['out'], $screen['summary']['closing']], array_slice($total, 2, 3));
        $this->assertSame(1218500, $total[4]);

        $summary = $book['Ringkasan'];
        $this->assertSame($screen['summary']['opening'], $this->rowWith($summary, 'Saldo awal')[1]);
        $this->assertSame($screen['summary']['in'], $this->rowWith($summary, 'Total masuk')[1]);
        $this->assertSame($screen['summary']['out'], $this->rowWith($summary, 'Total keluar')[1]);
        $this->assertSame($screen['summary']['closing'], $this->rowWith($summary, 'Saldo akhir')[1]);
        $this->assertSame(1500000, $this->rowWith($summary, 'Sisa pinjaman ke Kas Bapak-bapak')[1]);
        $this->assertSame([80000, 100], array_slice($this->rowWith($summary, 'Pembangunan fasum'), 1, 2));
        $this->rowWith($summary, 'Kebijakan: ±80% jimpitan untuk fasum sesuai rapat warga.');
        $this->assertSame(1, $this->rowWith($summary, 'Malam ada setoran')[1]);
    }

    // F09-15
    public function test_resident_recap_excel_matches_the_screen_and_respects_the_block_filter(): void
    {
        $screen = $this->screen('/griya-demo/laporan/penghuni/2026-11');
        $rows = $this->workbook('/griya-demo/laporan/penghuni/2026-11/excel', 'rekap-penghuni-2026-11-griya-demo.xlsx')['Rekap penghuni'];

        $this->assertSame(['Rumah', 'Penghuni', 'Saldo awal', 'Setor', 'Kewajiban', 'Saldo akhir', 'Hari setor', 'Tertutup', 'Menunggak'], $this->rowWith($rows, 'Rumah'));

        foreach ($screen['rows'] as $row) {
            $line = $this->rowWith($rows, $row['house']);
            $this->assertSame(
                [$row['resident'], $row['opening_balance'], $row['contributed'], $row['obligation'], $row['closing_balance'], $row['paid_days'], $row['covered_days'], $row['arrears_days']],
                array_slice($line, 1),
            );
        }

        // Bu Rina: 20.000 − 15.000 = +5.000; Pak Telat: −15.000 (angka negatif sungguhan, bukan teks "−15.000").
        $this->assertSame(5000, $this->rowWith($rows, 'A-07')[5]);
        $this->assertSame(-15000, $this->rowWith($rows, 'B-01')[5]);

        $total = $this->rowWith($rows, 'Total');
        $this->assertSame('2 penghuni', $total[1]);
        $this->assertSame(
            [$screen['totals']['opening_balance'], $screen['totals']['contributed'], $screen['totals']['obligation'], $screen['totals']['closing_balance'], $screen['totals']['paid_days'], $screen['totals']['covered_days'], $screen['totals']['arrears_days']],
            array_slice($total, 2),
        );
        $this->assertSame(-10000, $total[5]);

        // Filter blok: hanya Blok A, nama berkas ikut.
        $blockA = $this->workbook('/griya-demo/laporan/penghuni/2026-11/excel?blok=A', 'rekap-penghuni-2026-11-blok-a-griya-demo.xlsx')['Rekap penghuni'];
        $this->assertSame('November 2026 · Blok A', $blockA[2][0]);
        $this->assertSame('1 penghuni', $this->rowWith($blockA, 'Total')[1]);
        $this->assertNotContains('Pak Telat', array_column($blockA, 1));
    }

    // F09-15
    public function test_yearly_excel_has_the_cash_sheet_and_one_number_per_matrix_cell(): void
    {
        $screen = $this->screen('/griya-demo/laporan/tahunan/2026');
        $book = $this->workbook('/griya-demo/laporan/tahunan/2026/excel', 'laporan-tahunan-2026-griya-demo.xlsx');

        $this->assertSame(['Kas tahunan', 'Setor per penghuni', 'Saldo per penghuni'], array_keys($book));

        $cash = $book['Kas tahunan'];
        $this->assertSame('Laporan Tahunan Jimpitan', $cash[1][0]);
        $this->assertSame($screen['cash']['patrol_deposits'], $this->rowWith($cash, 'Jimpitan lewat ronda')[1]);
        $this->assertSame($screen['cash']['total_in'], $this->rowWith($cash, 'Total masuk')[1]);
        $this->assertSame($screen['cash']['total_out'], $this->rowWith($cash, 'Total keluar')[1]);
        $this->assertSame(1218500, $this->rowWith($cash, 'Saldo kas akhir')[1]);
        $this->assertSame(['Nov', 1298500, 80000, 1218500, 'Belum'], $this->rowWith($cash, 'Nov'));
        // Bulan di luar pembukuan: tanpa angka.
        $this->assertSame('', implode('', array_slice($this->rowWith($cash, 'Jan'), 1)));

        $contributed = $book['Setor per penghuni'];
        $header = $this->rowWith($contributed, 'Rumah');
        $this->assertSame(['Rumah', 'Penghuni', 'Jan'], array_slice($header, 0, 3));
        $this->assertSame(['Des', 'Total setor'], array_slice($header, 13));

        // Kolom November = indeks 2 + 10.
        $rina = $this->rowWith($contributed, 'A-07');
        $this->assertSame(20000, $rina[12]);
        $this->assertSame('', (string) $rina[2]);
        $this->assertSame($screen['rows'][0]['contributed'], $rina[14]);
        $this->assertSame($screen['totals']['contributed'], $this->rowWith($contributed, 'Total')[14]);

        $balances = $book['Saldo per penghuni'];
        $this->assertSame($screen['rows'][0]['months'][10]['closing_balance'], $this->rowWith($balances, 'A-07')[12]);
        $this->assertSame($screen['rows'][1]['closing_balance'], $this->rowWith($balances, 'B-01')[14]);
        $this->assertLessThan(0, $this->rowWith($balances, 'B-01')[14]);
        $this->assertSame($screen['totals']['closing_balance'], $this->rowWith($balances, 'Total')[14]);
    }

    // F09-16
    public function test_closed_month_exports_the_snapshot_and_is_labelled_revised_after_a_correction(): void
    {
        $this->inTenant(function (): void {
            // Semua malam harus beres sebelum tutup buku.
            foreach (range(1, 30) as $day) {
                if ($day !== 12) {
                    PatrolSession::factory()->noSession('Libur')->create(['date' => sprintf('2026-11-%02d', $day)]);
                }
            }

            $this->app->make(BookClosingService::class)->close('2026-11', $this->treasurer);
        });

        $ledger = $this->workbook('/griya-demo/laporan/kas/2026-11/excel')['Buku kas'];
        $this->assertSame('Tutup buku · 5 Des 2026', $ledger[3][0]);
        $this->assertSame(1218500, $this->rowWith($ledger, 'Total', 1)[4]);
        $this->assertSame('Tutup buku · 5 Des 2026', $this->workbook('/griya-demo/laporan/penghuni/2026-11/excel')['Rekap penghuni'][3][0]);

        // Koreksi setelah tutup buku: label "direvisi" dan angka dihitung ulang, sama dengan layar.
        $expense = $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::Expense)->sole());
        $this->post("/griya-demo/bendahara/koreksi/pengeluaran/{$expense->id}", ['amount' => 70000, 'reason' => 'Salah baca nota'])->assertSessionHasNoErrors();

        $screen = $this->screen('/griya-demo/laporan/kas/2026-11');
        $this->assertTrue($screen['closing']['revised']);

        $ledger = $this->workbook('/griya-demo/laporan/kas/2026-11/excel')['Buku kas'];
        $this->assertSame('Tutup buku · 5 Des 2026 · direvisi', $ledger[3][0]);
        $this->assertSame($screen['summary']['closing'], $this->rowWith($ledger, 'Total', 1)[4]);
        $this->assertSame(1228500, $screen['summary']['closing']);
    }

    public function test_excel_export_follows_the_same_access_and_month_rules_as_the_reports(): void
    {
        foreach (['/griya-demo/laporan/kas/2026-10/excel', '/griya-demo/laporan/penghuni/2027-01/excel', '/griya-demo/laporan/tahunan/2025/excel'] as $url) {
            $this->get($url)->assertNotFound();
        }

        // Admin boleh; tamu ke halaman login.
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::query()->withoutGlobalScopes()->where('name', 'Pak Admin')->sole());
        $this->read($this->get('/griya-demo/laporan/kas/2026-11/excel')->assertOk());

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        foreach (['/griya-demo/laporan/kas/2026-11/excel', '/griya-demo/laporan/penghuni/2026-11/excel', '/griya-demo/laporan/tahunan/2026/excel'] as $url) {
            $this->get($url)->assertRedirect('/griya-demo/login');
        }
    }
}
