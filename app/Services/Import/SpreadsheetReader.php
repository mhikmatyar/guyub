<?php

namespace App\Services\Import;

use DateTimeInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Pembaca/penulis lembar kerja sederhana (.xlsx dan .csv) di atas openspout.
 * Hanya lembar pertama yang dibaca.
 */
class SpreadsheetReader
{
    /**
     * Baris-baris lembar pertama dengan kunci nomor baris di file (mulai 1).
     * Sel tanggal dikembalikan sebagai DateTimeInterface; sisanya skalar.
     *
     * @return array<int, list<mixed>>
     */
    public function rows(string $path, string $extension, int $maxRows): array
    {
        $reader = strtolower($extension) === 'xlsx'
            ? new XlsxReader
            : new CsvReader(new CsvOptions(FIELD_DELIMITER: $this->detectDelimiter($path)));

        $reader->open($path);

        try {
            $rows = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $values = array_map(
                        fn (mixed $value) => is_string($value) ? trim($value) : $value,
                        $row->toArray(),
                    );

                    if ($this->isBlank($values)) {
                        continue;
                    }

                    $rows[$number] = $values;

                    // Satu baris lebih dari batas sudah cukup untuk tahu filenya terlalu panjang.
                    if (count($rows) > $maxRows) {
                        break;
                    }
                }

                break;
            }

            return $rows;
        } finally {
            $reader->close();
        }
    }

    /**
     * Tulis file .xlsx satu lembar.
     *
     * @param  list<list<mixed>>  $rows
     */
    public function writeXlsx(string $path, array $rows): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();
    }

    /**
     * Excel berbahasa Indonesia mengekspor CSV dengan titik koma.
     */
    private function detectDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $firstLine = $handle === false ? '' : (string) fgets($handle);

        if ($handle !== false) {
            fclose($handle);
        }

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }

    /**
     * @param  list<mixed>  $values
     */
    private function isBlank(array $values): bool
    {
        foreach ($values as $value) {
            if ($value instanceof DateTimeInterface || ($value !== null && $value !== '')) {
                return false;
            }
        }

        return true;
    }
}
