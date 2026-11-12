<?php

namespace App\Services;

use App\Models\House;
use App\Services\Import\SpreadsheetReader;
use App\Support\HouseCode;
use App\Support\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Import awal rumah & penghuni dari Excel/CSV (PRD F-02).
 *
 * Kolom (baris pertama = judul kolom): Blok, Nomor, Nama Penghuni, No HP, Mulai Menghuni, Catatan.
 * - Rumah yang sudah ada dilewati tanpa diubah, jadi mengimpor file yang sama dua kali tidak membuat data dobel.
 * - Baris tanpa nama penghuni menjadi rumah kosong.
 * - Baris tidak valid dilaporkan dengan nomor barisnya; baris valid tetap diimpor.
 */
class HouseImportService
{
    public const MAX_ROWS = 1000;

    public const STATUS_NEW = 'new';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_ERROR = 'error';

    /**
     * Judul kolom yang dikenali (huruf kecil, tanpa tanda baca) → nama kolom internal.
     */
    private const HEADERS = [
        'blok' => 'block',
        'block' => 'block',
        'nomor' => 'number',
        'no' => 'number',
        'no rumah' => 'number',
        'nomor rumah' => 'number',
        'nama' => 'resident_name',
        'nama penghuni' => 'resident_name',
        'penghuni' => 'resident_name',
        'no hp' => 'phone',
        'hp' => 'phone',
        'nomor hp' => 'phone',
        'telepon' => 'phone',
        'mulai menghuni' => 'starts_on',
        'mulai' => 'starts_on',
        'tanggal masuk' => 'starts_on',
        'catatan' => 'notes',
        'keterangan' => 'notes',
    ];

    public const TEMPLATE_HEADER = ['Blok', 'Nomor', 'Nama Penghuni', 'No HP', 'Mulai Menghuni', 'Catatan'];

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly OccupancyService $occupancies,
    ) {}

    /**
     * Periksa file tanpa menyimpan apa pun.
     *
     * @return array{rows: list<array<string, mixed>>, summary: array{total: int, new: int, residents: int, skipped: int, errors: int}}
     *
     * @throws ValidationException bila file tidak bisa dibaca sama sekali
     */
    public function analyze(string $path, string $extension): array
    {
        try {
            $raw = $this->reader->rows($path, $extension, self::MAX_ROWS + 1);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'File tidak bisa dibaca. Pastikan berformat Excel (.xlsx) atau CSV.']);
        }

        if ($raw === []) {
            throw ValidationException::withMessages(['file' => 'File kosong.']);
        }

        $headerRow = array_key_first($raw);
        $columns = $this->mapColumns($raw[$headerRow]);
        unset($raw[$headerRow]);

        if (! isset($columns['block'], $columns['number'])) {
            throw ValidationException::withMessages([
                'file' => 'Baris pertama harus berisi judul kolom, paling sedikit "Blok" dan "Nomor". Pakai file contoh sebagai acuan.',
            ]);
        }

        if ($raw === []) {
            throw ValidationException::withMessages(['file' => 'File hanya berisi judul kolom, belum ada data rumah.']);
        }

        if (count($raw) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'File terlalu panjang. Paling banyak '.self::MAX_ROWS.' baris rumah per file.']);
        }

        $existing = House::query()->pluck('code')->flip();
        $defaultStart = $this->defaultStartDate();
        $seen = [];
        $rows = [];

        foreach ($raw as $line => $values) {
            $row = $this->analyzeRow($line, $values, $columns, $defaultStart);

            if ($row['status'] !== self::STATUS_ERROR) {
                if (isset($seen[$row['code']])) {
                    $row['status'] = self::STATUS_ERROR;
                    $row['message'] = "Rumah {$row['code']} sudah ada di baris {$seen[$row['code']]}.";
                } else {
                    $seen[$row['code']] = $line;

                    if ($existing->has($row['code'])) {
                        $row['status'] = self::STATUS_SKIPPED;
                        $row['message'] = 'Rumah sudah terdaftar; dilewati.';
                    }
                }
            }

            $rows[] = $row;
        }

        return ['rows' => $rows, 'summary' => $this->summarize($rows)];
    }

    /**
     * Impor semua baris berstatus "new". Baris yang gagal saat disimpan ikut dilaporkan.
     *
     * @return array{summary: array{total: int, new: int, residents: int, skipped: int, errors: int}, failed: list<array{line: int, code: ?string, message: string}>}
     */
    public function import(string $path, string $extension): array
    {
        $analysis = $this->analyze($path, $extension);
        $rows = [];

        foreach ($analysis['rows'] as $row) {
            if ($row['status'] === self::STATUS_NEW) {
                try {
                    DB::transaction(function () use ($row): void {
                        $house = House::query()->create([
                            'block' => $row['block'],
                            'number' => $row['number'],
                            'notes' => $row['notes'],
                        ]);

                        if ($row['resident_name'] !== null) {
                            $this->occupancies->start($house, [
                                'resident_name' => $row['resident_name'],
                                'phone' => $row['phone'],
                                'starts_on' => $row['starts_on'],
                            ]);
                        }
                    });
                } catch (ValidationException $exception) {
                    $row['status'] = self::STATUS_ERROR;
                    $row['message'] = collect($exception->errors())->flatten()->first();
                }
            }

            $rows[] = $row;
        }

        return [
            'summary' => $this->summarize($rows),
            'failed' => array_values(array_map(
                fn (array $row) => ['line' => $row['line'], 'code' => $row['code'], 'message' => $row['message']],
                array_filter($rows, fn (array $row) => $row['status'] === self::STATUS_ERROR),
            )),
        ];
    }

    /**
     * Isi file contoh (judul kolom + dua baris contoh).
     *
     * @return list<list<string>>
     */
    public function templateRows(): array
    {
        return [
            self::TEMPLATE_HEADER,
            ['A', '01', 'Pak Contoh', '081234567890', $this->defaultStartDate()->format('d/m/Y'), 'Rumah pojok'],
            ['A', '02', '', '', '', 'Rumah kosong: nama penghuni tidak diisi'],
        ];
    }

    /**
     * @param  list<mixed>  $headerValues
     * @return array<string, int> nama kolom internal → indeks kolom
     */
    private function mapColumns(array $headerValues): array
    {
        $columns = [];

        foreach ($headerValues as $index => $title) {
            $key = trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $title)) ?? '');

            if (isset(self::HEADERS[$key]) && ! isset($columns[self::HEADERS[$key]])) {
                $columns[self::HEADERS[$key]] = $index;
            }
        }

        return $columns;
    }

    /**
     * @param  list<mixed>  $values
     * @param  array<string, int>  $columns
     * @return array<string, mixed>
     */
    private function analyzeRow(int $line, array $values, array $columns, CarbonImmutable $defaultStart): array
    {
        $cell = fn (string $column): mixed => isset($columns[$column]) ? ($values[$columns[$column]] ?? null) : null;
        $text = fn (string $column): string => $cell($column) instanceof DateTimeInterface ? '' : trim((string) ($cell($column) ?? ''));

        $format = HouseCode::currentFormat();
        $block = HouseCode::block($text('block'));
        $number = HouseCode::number($text('number'), $format);
        $name = $text('resident_name');
        $phone = $text('phone') === '' ? null : PhoneNumber::normalize($text('phone'));
        $notes = $text('notes') === '' ? null : $text('notes');

        $row = [
            'line' => $line,
            'block' => $block,
            'number' => $number,
            'code' => $block !== '' && $number !== '' ? HouseCode::code($block, $number, $format) : null,
            'resident_name' => $name === '' ? null : $name,
            'phone' => $phone,
            'starts_on' => null,
            'notes' => $notes,
            'status' => self::STATUS_NEW,
            'message' => null,
        ];

        $error = match (true) {
            $block === '' => 'Blok kosong.',
            $number === '' => 'Nomor rumah kosong.',
            ! HouseCode::isValidPart($block) => 'Blok hanya boleh huruf dan angka, paling panjang 10 karakter.',
            ! HouseCode::isValidPart($number) => 'Nomor rumah hanya boleh huruf dan angka, paling panjang 10 karakter.',
            mb_strlen($name) > 100 => 'Nama penghuni paling panjang 100 huruf.',
            $phone !== null && preg_match('/^0[0-9]{7,14}$/', $phone) !== 1 => 'Nomor HP tidak benar.',
            $notes !== null && mb_strlen($notes) > 500 => 'Catatan paling panjang 500 huruf.',
            default => null,
        };

        if ($error === null && $name !== '') {
            $start = $this->parseDate($cell('starts_on'), $defaultStart);

            if ($start === null) {
                $error = 'Tanggal mulai menghuni tidak benar. Tulis seperti 01/11/2026.';
            } else {
                $row['starts_on'] = $start->toDateString();
            }
        }

        if ($error !== null) {
            $row['status'] = self::STATUS_ERROR;
            $row['message'] = $error;
        }

        return $row;
    }

    /**
     * Sel tanggal Excel, "DD/MM/YYYY", "DD-MM-YYYY", atau "YYYY-MM-DD". Kosong = tanggal bawaan.
     */
    private function parseDate(mixed $value, CarbonImmutable $default): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::parse($value->format('Y-m-d'));
        }

        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return $default;
        }

        // Tanggal Excel yang terbaca sebagai nomor seri (jumlah hari sejak 30/12/1899), kira-kira tahun 1954–2119.
        if (ctype_digit($text) && (int) $text >= 20000 && (int) $text <= 80000) {
            return CarbonImmutable::parse('1899-12-30')->addDays((int) $text);
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $text);

            if ($date === false) {
                continue;
            }

            // Tolak tanggal yang "digulung" PHP (mis. 31/02/2026); "1/11/2026" tanpa nol di depan tetap diterima.
            $withoutLeadingZero = str_replace(['d', 'm'], ['j', 'n'], $format);

            if ($date->format($format) === $text || $date->format($withoutLeadingZero) === $text) {
                return CarbonImmutable::parse($date->format('Y-m-d'));
            }
        }

        return null;
    }

    /**
     * Tanggal mulai menghuni bila kolomnya kosong: tanggal mulai pakai perumahan, atau hari ini.
     */
    private function defaultStartDate(): CarbonImmutable
    {
        $tenant = app(TenantContext::class)->require();

        return $tenant->go_live_date !== null
            ? CarbonImmutable::parse($tenant->go_live_date->toDateString())
            : CarbonImmutable::now($tenant->timezone)->startOfDay();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{total: int, new: int, residents: int, skipped: int, errors: int}
     */
    private function summarize(array $rows): array
    {
        $count = fn (string $status) => count(array_filter($rows, fn (array $row) => $row['status'] === $status));

        return [
            'total' => count($rows),
            'new' => $count(self::STATUS_NEW),
            'residents' => count(array_filter(
                $rows,
                fn (array $row) => $row['status'] === self::STATUS_NEW && $row['resident_name'] !== null,
            )),
            'skipped' => $count(self::STATUS_SKIPPED),
            'errors' => $count(self::STATUS_ERROR),
        ];
    }
}
