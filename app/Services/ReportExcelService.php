<?php

namespace App\Services;

use App\Support\Format;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Ekspor Excel laporan (F-09). Menyusun lembar kerja dari hasil ReportService yang sama dengan
 * halaman layar dan PDF, jadi angkanya selalu sama. Uang dan jumlah hari ditulis sebagai sel angka
 * (bukan teks berformat) supaya bisa dijumlah dan disaring di Excel; tanggal sebagai sel tanggal.
 *
 * Bentuk lembar: ['name' => string, 'widths' => list<float>, 'rows' => list<array{kind: ?string, cells: list<mixed>}>].
 * Sel adalah nilai polos atau ['value' => mixed, 'format' => string].
 */
class ReportExcelService
{
    private const MONEY = '#,##0';

    private const SIGNED = '+#,##0;-#,##0;0';

    private const DATE = 'dd/mm/yyyy';

    private const PERCENT = '0"%"';

    private const HEAD_BACKGROUND = '1F5C3F';

    private const TOTAL_BACKGROUND = 'F4F5F2';

    /**
     * Laporan kas bulanan: lembar buku kas dan lembar ringkasan.
     *
     * @param  array<string, mixed>  $report  hasil ReportService::cashMonthly()
     * @return list<array<string, mixed>>
     */
    public function cash(array $report, string $tenantName): array
    {
        $ledger = [
            ...$this->heading($tenantName, 'Laporan Kas Jimpitan', Format::month($report['month']), $report['closing']),
            $this->row('head', ['Tanggal', 'Keterangan', 'Masuk', 'Keluar', 'Saldo']),
            $this->row('strong', [$this->date($report['from']), 'Saldo awal', null, null, $this->money($report['opening_balance'])]),
        ];

        foreach ($report['rows'] as $row) {
            $ledger[] = $this->row($row['type'] === 'night' ? 'muted' : null, [
                $this->date($row['date']),
                $row['description'],
                $row['in'] > 0 ? $this->money($row['in']) : null,
                $row['out'] > 0 ? $this->money($row['out']) : null,
                $row['balance'] === null ? null : $this->money($row['balance']),
            ]);
        }

        $ledger[] = $this->row('total', [
            null,
            'Total',
            $this->money($report['summary']['in']),
            $this->money($report['summary']['out']),
            $this->money($report['summary']['closing']),
        ]);

        $summary = [
            ...$this->heading($tenantName, 'Ringkasan Kas', Format::month($report['month']), $report['closing']),
            $this->row('head', ['Ringkasan', 'Jumlah (Rp)', null]),
            $this->row(null, ['Saldo awal', $this->money($report['summary']['opening']), null]),
            $this->row(null, ['Total masuk', $this->money($report['summary']['in']), null]),
            $this->row(null, ['Total keluar', $this->money($report['summary']['out']), null]),
            $this->row('total', ['Saldo akhir', $this->money($report['summary']['closing']), null]),
        ];

        foreach ($report['loans'] as $loan) {
            $summary[] = $this->row(null, ["Sisa pinjaman ke {$loan['lender']}", $this->money($loan['outstanding']), null]);
        }

        $summary[] = $this->row(null, []);
        $summary[] = $this->row('head', ['Penggunaan dana', 'Jumlah (Rp)', 'Persen']);

        foreach ($report['usage'] as $item) {
            $summary[] = $this->row(null, [$item['name'], $this->money($item['amount']), $this->percent($item['percent'])]);
        }

        if ($report['usage'] === []) {
            $summary[] = $this->row('muted', ['Belum ada pengeluaran bulan ini.']);
        }

        $summary[] = $this->row(null, []);
        $summary[] = $this->row('muted', ['Cicilan pinjaman dihitung ke keperluannya.']);

        foreach ($report['policy_notes'] as $note) {
            $summary[] = $this->row('muted', ["Kebijakan: {$note['body']}"]);
        }

        $summary[] = $this->row(null, ['Malam ada setoran', $report['income_nights']['with'], "dari {$report['income_nights']['of']} malam"]);

        return [
            ['name' => 'Buku kas', 'widths' => [13, 52, 15, 15, 16], 'rows' => $ledger],
            ['name' => 'Ringkasan', 'widths' => [44, 18, 16], 'rows' => $summary],
        ];
    }

    /**
     * Rekap iuran per penghuni untuk satu bulan.
     *
     * @param  array<string, mixed>  $report  hasil ReportService::residentMonthly()
     * @return list<array<string, mixed>>
     */
    public function residents(array $report, string $tenantName): array
    {
        $period = Format::month($report['month']).($report['block'] ? " · Blok {$report['block']}" : '');
        $rows = [
            ...$this->heading($tenantName, 'Rekap Iuran per Penghuni', $period, $report['closing']),
            $this->row('head', ['Rumah', 'Penghuni', 'Saldo awal', 'Setor', 'Kewajiban', 'Saldo akhir', 'Hari setor', 'Tertutup', 'Menunggak']),
        ];

        foreach ($report['rows'] as $row) {
            $rows[] = $this->row(null, $this->residentCells($row['house'], $row['resident'], $row));
        }

        $rows[] = $this->row('total', $this->residentCells('Total', count($report['rows']).' penghuni', $report['totals']));
        $rows[] = $this->row(null, []);
        $rows[] = $this->row('muted', ['Saldo akhir = saldo awal + setor − kewajiban. "Tertutup" = hari tanpa setoran yang masih tertutup saldo; "Menunggak" = hari tanpa setoran saat saldo sudah minus.']);

        return [['name' => 'Rekap penghuni', 'widths' => [10, 30, 14, 14, 14, 14, 12, 12, 12], 'rows' => $rows]];
    }

    /**
     * Laporan tahunan: kas tahunan, lalu matriks 12 bulan per penghuni (setor dan saldo akhir di lembar terpisah
     * supaya tiap sel berisi satu angka).
     *
     * @param  array<string, mixed>  $report  hasil ReportService::yearly()
     * @return list<array<string, mixed>>
     */
    public function yearly(array $report, string $tenantName): array
    {
        $cash = $report['cash'];
        $period = "Tahun {$report['year']} · sampai ".Format::date($report['through']).($report['block'] ? " · Blok {$report['block']}" : '');
        $monthNames = array_map(fn (int $index) => Format::monthShort($index), array_keys($report['months']));

        $cashRows = [
            ...$this->heading($tenantName, 'Laporan Tahunan Jimpitan', $period),
            $this->row('head', ['Saldo awal & pemasukan', 'Jumlah (Rp)', null, null, null]),
            $this->row(null, ['Saldo kas awal tahun', $this->money($cash['opening'])]),
        ];

        foreach ([
            'Saldo awal saat mulai pakai' => $cash['opening_entries'],
            'Jimpitan lewat ronda' => $cash['patrol_deposits'],
            'Setoran langsung' => $cash['direct_deposits'],
            'Pinjaman masuk kas' => $cash['loan_disbursements'],
            'Koreksi masuk' => $cash['other_in'],
        ] as $label => $amount) {
            if ($amount > 0 || in_array($label, ['Jimpitan lewat ronda', 'Setoran langsung'], true)) {
                $cashRows[] = $this->row(null, [$label, $this->money($amount)]);
            }
        }

        $cashRows[] = $this->row('total', ['Total masuk', $this->money($cash['total_in']), null, null, null]);
        $cashRows[] = $this->row(null, []);
        $cashRows[] = $this->row('head', ['Penggunaan dana & saldo akhir', 'Jumlah (Rp)', 'Persen', null, null]);

        foreach ($cash['expenses'] as $item) {
            $cashRows[] = $this->row(null, [$item['name'], $this->money($item['amount']), $this->percent($item['percent'])]);
        }

        if ($cash['other_out'] > 0) {
            $cashRows[] = $this->row(null, ['Koreksi keluar', $this->money($cash['other_out'])]);
        }

        $cashRows[] = $this->row('total', ['Total keluar', $this->money($cash['total_out']), null, null, null]);
        $cashRows[] = $this->row('strong', ['Saldo kas akhir', $this->money($cash['closing'])]);

        foreach ($cash['loans'] as $loan) {
            $cashRows[] = $this->row(null, ["Sisa pinjaman ke {$loan['lender']}", $this->money($loan['outstanding'])]);
        }

        $cashRows[] = $this->row(null, []);
        $cashRows[] = $this->row('head', ['Bulan', 'Masuk', 'Keluar', 'Saldo akhir', 'Tutup buku']);

        foreach ($cash['months'] as $index => $month) {
            $cashRows[] = $month['closing'] === null
                ? $this->row('muted', [$monthNames[$index]])
                : $this->row(null, [$monthNames[$index], $this->money($month['in']), $this->money($month['out']), $this->money($month['closing']), $month['closed'] ? 'Ya' : 'Belum']);
        }

        $matrix = function (string $title, string $column, string $totalLabel, string $totalKey, string $format) use ($report, $tenantName, $period, $monthNames, $cash): array {
            $rows = [
                ...$this->heading($tenantName, $title, $period),
                $this->row('head', ['Rumah', 'Penghuni', ...$monthNames, $totalLabel]),
            ];

            foreach ($report['rows'] as $row) {
                $rows[] = $this->row(null, [
                    $row['house'],
                    $row['resident'],
                    ...array_map(fn (?array $cell) => $cell === null ? null : $this->number($cell[$column], $format), $row['months']),
                    $this->number($row[$totalKey], $format),
                ]);
            }

            $rows[] = $this->row('total', [
                'Total',
                count($report['rows']).' penghuni',
                ...array_map(
                    fn (array $cell, int $index) => $cash['months'][$index]['closing'] === null ? null : $this->number($cell[$column], $format),
                    $report['totals']['months'],
                    array_keys($report['totals']['months']),
                ),
                $this->number($report['totals'][$totalKey], $format),
            ]);

            return $rows;
        };

        $widths = [10, 30, ...array_fill(0, 12, 11), 14];

        return [
            ['name' => 'Kas tahunan', 'widths' => [38, 16, 16, 16, 14], 'rows' => $cashRows],
            ['name' => 'Setor per penghuni', 'widths' => $widths, 'rows' => $matrix('Setoran per Penghuni', 'contributed', 'Total setor', 'contributed', self::MONEY)],
            ['name' => 'Saldo per penghuni', 'widths' => $widths, 'rows' => $matrix('Saldo Akhir per Penghuni', 'closing_balance', 'Saldo akhir', 'closing_balance', self::SIGNED)],
        ];
    }

    /**
     * Tulis lembar-lembar ke berkas .xlsx.
     *
     * @param  list<array<string, mixed>>  $sheets
     */
    public function write(string $path, array $sheets, string $title): void
    {
        $writer = new Writer(new Options(properties: new Properties(title: $title, application: 'Guyub', creator: 'Guyub', lastModifiedBy: 'Guyub')));
        $writer->openToFile($path);
        $styles = [];

        foreach ($sheets as $index => $definition) {
            $sheet = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($definition['name']);

            foreach ($definition['widths'] as $column => $width) {
                $sheet->setColumnWidth($width, $column + 1);
            }

            foreach ($definition['rows'] as $row) {
                $writer->addRow(new Row(array_map(function (mixed $cell) use ($row, &$styles): Cell {
                    [$value, $format] = is_array($cell) ? [$cell['value'], $cell['format']] : [$cell, null];
                    $key = $row['kind'].'|'.$format;

                    return Cell::fromValue($value, $styles[$key] ??= $this->style($row['kind'], $format));
                }, $row['cells'])));
            }
        }

        $writer->close();
    }

    private function style(?string $kind, ?string $format): Style
    {
        $style = match ($kind) {
            'title' => (new Style)->withFontBold(true)->withFontSize(14),
            'head' => (new Style)->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor(self::HEAD_BACKGROUND),
            'total' => (new Style)->withFontBold(true)->withBackgroundColor(self::TOTAL_BACKGROUND),
            'strong' => (new Style)->withFontBold(true),
            'muted' => (new Style)->withFontItalic(true)->withFontColor('5F6A62'),
            default => new Style,
        };

        return $format === null ? $style : $style->withFormat($format);
    }

    /**
     * Kop lembar: nama perumahan, judul, periode, status tutup buku (bila ada), lalu satu baris kosong.
     *
     * @param  array<string, mixed>|null  $closing
     * @return list<array{kind: ?string, cells: list<mixed>}>
     */
    private function heading(string $tenantName, string $title, string $period, ?array $closing = null): array
    {
        $rows = [
            $this->row('strong', [$tenantName]),
            $this->row('title', [$title]),
            $this->row(null, [$period]),
        ];

        if ($closing !== null) {
            $rows[] = $this->row('muted', [$this->closingText($closing)]);
        }

        $rows[] = $this->row(null, []);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $closing
     */
    private function closingText(array $closing): string
    {
        if (! $closing['closed']) {
            return 'Belum tutup buku';
        }

        return 'Tutup buku · '.Format::date($closing['closed_at']).($closing['revised'] ? ' · direvisi' : '');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<mixed>
     */
    private function residentCells(string $house, string $resident, array $row): array
    {
        return [
            $house,
            $resident,
            $this->number($row['opening_balance'], self::SIGNED),
            $this->money($row['contributed']),
            $this->money($row['obligation']),
            $this->number($row['closing_balance'], self::SIGNED),
            $row['paid_days'],
            $row['covered_days'],
            $row['arrears_days'],
        ];
    }

    /**
     * @param  list<mixed>  $cells
     * @return array{kind: ?string, cells: list<mixed>}
     */
    private function row(?string $kind, array $cells): array
    {
        return ['kind' => $kind, 'cells' => $cells];
    }

    /**
     * @return array{value: int, format: string}
     */
    private function money(int $amount): array
    {
        return $this->number($amount, self::MONEY);
    }

    /**
     * @return array{value: int, format: string}
     */
    private function number(int $value, string $format): array
    {
        return ['value' => $value, 'format' => $format];
    }

    /**
     * @return array{value: int|float, format: string}
     */
    private function percent(int|float $percent): array
    {
        return ['value' => $percent, 'format' => self::PERCENT];
    }

    /**
     * @return array{value: DateTimeImmutable, format: string}
     */
    private function date(string $date): array
    {
        return ['value' => new DateTimeImmutable(substr($date, 0, 10)), 'format' => self::DATE];
    }
}
