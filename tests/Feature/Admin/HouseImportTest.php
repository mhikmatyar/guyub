<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\BookClosing;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HouseImportService;
use App\Services\Import\SpreadsheetReader;
use App\Support\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseImportTest extends TestCase
{
    use RefreshDatabase;

    private const IMPORT = '/griya-demo/admin/rumah/import';

    private const HEADER = ['Blok', 'Nomor', 'Nama Penghuni', 'No HP', 'Mulai Menghuni', 'Catatan'];

    private Tenant $tenant;

    private TenantContext $context;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2026-11-20 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]));
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function xlsx(array $rows, string $name = 'rumah.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'guyub-test-').'.xlsx';
        $this->tempFiles[] = $path;
        (new SpreadsheetReader)->writeXlsx($path, $rows);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function csv(string $content, string $name = 'rumah.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'guyub-test-').'.csv';
        $this->tempFiles[] = $path;
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    private function check(UploadedFile $file): TestResponse
    {
        return $this->from(self::IMPORT)->post(self::IMPORT.'/periksa', ['file' => $file]);
    }

    /**
     * Unggah, periksa, lalu impor. Mengembalikan hasil impor dari sesi.
     *
     * @return array<string, mixed>
     */
    private function import(UploadedFile $file): array
    {
        $preview = $this->check($file)->assertRedirect(self::IMPORT)->getSession()->get('import_preview');

        return $this->post(self::IMPORT, ['token' => $preview['token'], 'extension' => $preview['extension']])
            ->assertRedirect(self::IMPORT)
            ->getSession()
            ->get('import_result');
    }

    /**
     * @return list<list<mixed>>
     */
    private function hundredHouses(): array
    {
        $rows = [self::HEADER];

        foreach (['A', 'B', 'C', 'D', 'E'] as $block) {
            foreach (range(1, 20) as $number) {
                $vacant = $block === 'E' && $number > 16;
                $rows[] = [$block, $number, $vacant ? '' : "Pak {$block}{$number}", $vacant ? '' : '0812'.str_pad((string) (ord($block) * 100 + $number), 8, '0', STR_PAD_LEFT), '', ''];
            }
        }

        return $rows;
    }

    private function houseCount(): int
    {
        return $this->inTenant(fn () => House::query()->count());
    }

    public function test_import_page_explains_the_columns_and_limits(): void
    {
        $this->get(self::IMPORT)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Houses/Import')
            ->where('columns', self::HEADER)
            ->where('maxFileKb', 2048)
            ->where('maxRows', 1000)
            ->where('preview', null)
            ->where('result', null)
        );
    }

    public function test_template_can_be_downloaded_and_imported_as_is(): void
    {
        $response = $this->get(self::IMPORT.'/contoh')->assertOk();

        $this->assertStringContainsString('contoh-import-rumah.xlsx', (string) $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'guyub-test-').'.xlsx';
        $this->tempFiles[] = $path;
        copy($response->baseResponse->getFile()->getPathname(), $path);

        $result = $this->import(new UploadedFile($path, 'contoh-import-rumah.xlsx', null, null, true));

        $this->assertSame(['total' => 2, 'new' => 2, 'residents' => 1, 'skipped' => 0, 'errors' => 0], $result['summary']);
        $this->assertSame('2026-11-01', $this->inTenant(fn () => Occupancy::query()->sole()->starts_on->toDateString()));
    }

    // F02-12
    public function test_previewing_does_not_save_anything(): void
    {
        $this->check($this->xlsx($this->hundredHouses()))->assertRedirect(self::IMPORT);

        $this->assertSame(0, $this->houseCount());

        $this->get(self::IMPORT)->assertInertia(fn (Assert $page) => $page
            ->where('preview.file_name', 'rumah.xlsx')
            ->where('preview.summary', ['total' => 100, 'new' => 100, 'residents' => 96, 'skipped' => 0, 'errors' => 0])
            ->has('preview.sample', 20)
            ->where('preview.sample.0.line', 2)
            ->where('preview.sample.0.code', 'A-01')
            ->where('preview.sample.0.resident_name', 'Pak A1')
            ->where('preview.sample.0.starts_on', '2026-11-01')
            ->where('preview.problems', [])
        );
    }

    // F02-12
    public function test_importing_a_hundred_rows_creates_houses_and_residents(): void
    {
        $result = $this->import($this->xlsx($this->hundredHouses()));

        $this->assertSame(['total' => 100, 'new' => 100, 'residents' => 96, 'skipped' => 0, 'errors' => 0], $result['summary']);
        $this->assertSame([], $result['failed']);

        $this->inTenant(function (): void {
            $this->assertSame(100, House::query()->count());
            $this->assertSame(96, Occupancy::query()->count());
            $this->assertSame(0, House::query()->where('code', 'E-20')->sole()->occupancies()->count());

            $first = House::query()->where('code', 'A-01')->sole()->occupancies()->sole();

            $this->assertSame('Pak A1', $first->resident_name);
            $this->assertSame('081200006501', $first->phone);
            $this->assertSame('2026-11-01', $first->starts_on->toDateString());
            $this->assertNull($first->ends_on);
            $this->assertSame(0, $first->opening_balance);
        });

        // Ringkasan hasil tampil di halaman import.
        $this->get(self::IMPORT)->assertInertia(fn (Assert $page) => $page->where('result.summary.new', 100));
    }

    // F02-13
    public function test_invalid_and_duplicate_rows_are_reported_with_their_line_numbers(): void
    {
        $file = $this->xlsx([
            self::HEADER,
            ['A', '1', 'Pak Agus', '081234567890', '05/11/2026', 'Rumah pojok'],  // 2: benar
            ['A', '', 'Pak Tanpa Nomor', '', '', ''],                             // 3: nomor kosong
            ['A', '01', 'Pak Dobel', '', '', ''],                                 // 4: duplikat baris 2
            ['', '5', 'Pak Tanpa Blok', '', '', ''],                              // 5: blok kosong
            ['B', '2', 'Pak Budi', '12345', '', ''],                              // 6: HP salah
            ['B', '3', 'Pak Cahyo', '', '31/02/2026', ''],                        // 7: tanggal mustahil
            ['B', '4/5', '', '', '', ''],                                         // 8: nomor bersimbol
            ['C', '12a', '', '', '', ''],                                         // 9: benar, kosong
        ]);

        $this->check($file);

        $this->get(self::IMPORT)->assertInertia(fn (Assert $page) => $page
            ->where('preview.summary', ['total' => 8, 'new' => 2, 'residents' => 1, 'skipped' => 0, 'errors' => 6])
            ->where('preview.problems', fn ($problems) => collect($problems)->map(fn ($row) => $row['line'].': '.$row['message'])->all() === [
                '3: Nomor rumah kosong.',
                '4: Rumah A-01 sudah ada di baris 2.',
                '5: Blok kosong.',
                '6: Nomor HP tidak benar.',
                '7: Tanggal mulai menghuni tidak benar. Tulis seperti 01/11/2026.',
                '8: Nomor rumah hanya boleh huruf dan angka, paling panjang 10 karakter.',
            ])
        );

        $result = $this->import($file);

        $this->assertSame(2, $result['summary']['new']);
        $this->assertSame(6, $result['summary']['errors']);
        $this->assertSame([3, 4, 5, 6, 7, 8], array_column($result['failed'], 'line'));
        $this->assertSame(['A-01', 'C-12A'], $this->inTenant(fn () => House::query()->orderBy('code')->pluck('code')->all()));
        $this->assertSame('2026-11-05', $this->inTenant(fn () => Occupancy::query()->sole()->starts_on->toDateString()));
    }

    // F02-14
    public function test_importing_the_same_file_twice_creates_no_duplicates(): void
    {
        $rows = $this->hundredHouses();

        $this->import($this->xlsx($rows));
        $second = $this->import($this->xlsx($rows));

        $this->assertSame(['total' => 100, 'new' => 0, 'residents' => 0, 'skipped' => 100, 'errors' => 0], $second['summary']);
        $this->assertSame(100, $this->houseCount());
        $this->assertSame(96, $this->inTenant(fn () => Occupancy::query()->count()));
    }

    // F02-14
    public function test_existing_houses_are_left_untouched_and_new_ones_are_added(): void
    {
        $existing = $this->inTenant(function (): House {
            $house = House::factory()->create(['block' => 'A', 'number' => '01', 'notes' => 'Catatan lama']);
            Occupancy::factory()->for($house)->between('2026-01-01')->create(['resident_name' => 'Pak Lama']);

            return $house;
        });

        $result = $this->import($this->xlsx([
            self::HEADER,
            ['a', '1', 'Pak Pengganti', '', '', 'Catatan baru'],
            ['A', '2', 'Pak Baru', '', '', ''],
        ]));

        $this->assertSame(['total' => 2, 'new' => 1, 'residents' => 1, 'skipped' => 1, 'errors' => 0], $result['summary']);

        $this->inTenant(function () use ($existing): void {
            $this->assertSame('Catatan lama', $existing->fresh()->notes);
            $this->assertSame('Pak Lama', $existing->occupancies()->sole()->resident_name);
            $this->assertSame(2, House::query()->count());
        });
    }

    public function test_csv_with_semicolons_and_other_header_names_is_accepted(): void
    {
        $csv = "\u{FEFF}No Rumah;Blok;Penghuni;Telepon;Tanggal Masuk;Keterangan\r\n"
            ."7;A;Pak Agus;81234567890;2026-11-03;Dekat pos\r\n"
            ."8;A;;;;\r\n";

        $result = $this->import($this->csv($csv));

        $this->assertSame(['total' => 2, 'new' => 2, 'residents' => 1, 'skipped' => 0, 'errors' => 0], $result['summary']);

        $this->inTenant(function (): void {
            $house = House::query()->where('code', 'A-07')->sole();
            $resident = $house->occupancies()->sole();

            $this->assertSame('Dekat pos', $house->notes);
            $this->assertSame('Pak Agus', $resident->resident_name);
            $this->assertSame('081234567890', $resident->phone);
            $this->assertSame('2026-11-03', $resident->starts_on->toDateString());
        });
    }

    public function test_excel_date_and_number_cells_are_understood(): void
    {
        $result = $this->import($this->xlsx([
            self::HEADER,
            ['A', 7, 'Pak Agus', 81234567890, new DateTimeImmutable('2026-11-10'), ''],
            ['A', 8, 'Pak Budi', '', '1/11/2026', ''],
        ]));

        $this->assertSame(2, $result['summary']['new']);
        $this->assertSame(
            ['A-07' => '2026-11-10', 'A-08' => '2026-11-01'],
            $this->inTenant(fn () => House::query()->with('occupancies')->orderBy('code')->get()
                ->mapWithKeys(fn (House $house) => [$house->code => $house->occupancies->first()->starts_on->toDateString()])
                ->all()),
        );
        $this->assertSame('081234567890', $this->inTenant(fn () => House::query()->where('code', 'A-07')->sole()->occupancies()->sole()->phone));
    }

    public function test_rows_starting_in_a_closed_month_fail_while_the_rest_are_imported(): void
    {
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-11']));

        $result = $this->import($this->xlsx([
            self::HEADER,
            ['A', '1', 'Pak Agus', '', '15/11/2026', ''],
            ['A', '2', 'Pak Budi', '', '01/12/2026', ''],
        ]));

        $this->assertSame(1, $result['summary']['new']);
        $this->assertSame(2, $result['failed'][0]['line']);
        $this->assertStringContainsString('sudah tutup buku', $result['failed'][0]['message']);
        $this->assertSame(['A-02'], $this->inTenant(fn () => House::query()->pluck('code')->all()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableContents(): array
    {
        return [
            'tanpa judul kolom' => ["A,01,Pak Agus\nA,02,Pak Budi\n"],
            'hanya judul kolom' => ["Blok,Nomor,Nama Penghuni\n"],
            'kosong' => ["\n\n"],
        ];
    }

    // F02-15
    #[DataProvider('unreadableContents')]
    public function test_files_without_usable_content_are_rejected(string $content): void
    {
        $this->check($this->csv($content))->assertRedirect(self::IMPORT)->assertSessionHasErrors('file');

        $this->assertSame(0, $this->houseCount());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // F02-15, SEC-05
    public function test_wrong_file_types_and_oversized_files_are_rejected(): void
    {
        $this->check(UploadedFile::fake()->create('rumah.pdf', 100, 'application/pdf'))
            ->assertSessionHasErrors(['file' => 'File harus berformat Excel (.xlsx) atau CSV (.csv).']);
        $this->check(UploadedFile::fake()->create('skrip.php', 10, 'text/x-php'))->assertSessionHasErrors('file');
        $this->check(UploadedFile::fake()->create('rumah.xls', 10, 'application/vnd.ms-excel'))->assertSessionHasErrors('file');
        $this->check(UploadedFile::fake()->create('rumah.csv', 2049, 'text/csv'))
            ->assertSessionHasErrors(['file' => 'Ukuran file paling besar 2 MB.']);
        $this->from(self::IMPORT)->post(self::IMPORT.'/periksa', [])
            ->assertSessionHasErrors(['file' => 'Pilih file Excel atau CSV dulu.']);

        // PDF yang diberi nama .xlsx lolos pemeriksaan nama, tetapi gagal dibaca.
        $this->check(UploadedFile::fake()->createWithContent('palsu.xlsx', '%PDF-1.4 bukan excel'))->assertSessionHasErrors('file');

        $this->assertSame(0, $this->houseCount());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // F02-15
    public function test_files_with_too_many_rows_are_rejected(): void
    {
        $lines = ['Blok,Nomor'];

        foreach (range(1, HouseImportService::MAX_ROWS + 1) as $number) {
            $lines[] = 'A,'.$number;
        }

        $this->check($this->csv(implode("\n", $lines)))
            ->assertSessionHasErrors(['file' => 'File terlalu panjang. Paling banyak 1000 baris rumah per file.']);

        $this->assertSame(0, $this->houseCount());
    }

    // SEC-05
    public function test_uploads_are_stored_privately_under_a_random_name_and_removed_after_import(): void
    {
        $preview = $this->check($this->xlsx([self::HEADER, ['A', '1', '', '', '', '']], 'data rahasia warga.xlsx'))
            ->getSession()->get('import_preview');

        $files = Storage::disk('local')->allFiles();

        $this->assertSame(["tenants/{$this->tenant->id}/imports/{$preview['token']}.xlsx"], $files);
        $this->assertStringNotContainsString('rahasia', $files[0]);

        $this->post(self::IMPORT, ['token' => $preview['token'], 'extension' => 'xlsx'])->assertRedirect(self::IMPORT);

        $this->assertSame([], Storage::disk('local')->allFiles());

        // Token yang sama tidak bisa dipakai dua kali.
        $this->from(self::IMPORT)->post(self::IMPORT, ['token' => $preview['token'], 'extension' => 'xlsx'])
            ->assertSessionHasErrors(['file' => 'File sudah tidak tersedia. Unggah dan periksa lagi.']);
        $this->assertSame(1, $this->houseCount());
    }

    // SEC-05
    public function test_import_token_cannot_reach_other_files(): void
    {
        $other = Tenant::factory()->create(['slug' => 'perumahan-lain']);
        Storage::disk('local')->put("tenants/{$other->id}/imports/11111111-1111-4111-8111-111111111111.csv", "Blok,Nomor\nZ,1\n");

        $this->from(self::IMPORT)->post(self::IMPORT, ['token' => '11111111-1111-4111-8111-111111111111', 'extension' => 'csv'])
            ->assertSessionHasErrors('file');
        $this->from(self::IMPORT)->post(self::IMPORT, ['token' => '../../../.env', 'extension' => 'csv'])->assertSessionHasErrors('token');
        $this->from(self::IMPORT)->post(self::IMPORT, ['token' => '11111111-1111-4111-8111-111111111111', 'extension' => 'php'])
            ->assertSessionHasErrors('extension');

        $this->assertSame(0, House::withoutGlobalScopes()->count());
    }

    public function test_only_admins_can_import(): void
    {
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        $this->get(self::IMPORT)->assertForbidden();
        $this->get(self::IMPORT.'/contoh')->assertForbidden();
        $this->check($this->xlsx([self::HEADER, ['A', '1', '', '', '', '']]))->assertForbidden();

        auth()->logout();

        $this->get(self::IMPORT)->assertRedirect('/griya-demo/login');
        $this->assertSame(0, $this->houseCount());
    }
}
