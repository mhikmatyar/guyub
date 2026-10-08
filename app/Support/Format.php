<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Format tampilan sisi server (PDF, pesan), padanan resources/js/lib/format.js:
 * uang "Rp 1.250.000", saldo bertanda "+3.000" / "−1.500", tanggal berbahasa Indonesia.
 */
class Format
{
    private const MINUS = '−';

    private const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const MONTHS_LONG = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** 1250000 → "1.250.000" */
    public static function number(int $value): string
    {
        return ($value < 0 ? self::MINUS : '').number_format(abs($value), 0, ',', '.');
    }

    /** 1250000 → "Rp 1.250.000" */
    public static function rupiah(int $value): string
    {
        return ($value < 0 ? self::MINUS : '').'Rp '.number_format(abs($value), 0, ',', '.');
    }

    /** 3000 → "+3.000", -1500 → "−1.500", 0 → "0" */
    public static function signed(int $value): string
    {
        return $value === 0 ? '0' : ($value > 0 ? '+' : self::MINUS).number_format(abs($value), 0, ',', '.');
    }

    /** "2026-09-05" → "05 Sep" */
    public static function dateShort(CarbonInterface|string $date): string
    {
        $date = CarbonImmutable::parse($date);

        return $date->format('d').' '.self::MONTHS[$date->month - 1];
    }

    /** "2026-10-01" → "1 Okt 2026" */
    public static function date(CarbonInterface|string $date): string
    {
        $date = CarbonImmutable::parse($date);

        return $date->day.' '.self::MONTHS[$date->month - 1].' '.$date->year;
    }

    /** "2026-10-05" → "Senin, 5 Okt 2026" */
    public static function dateLong(CarbonInterface|string $date): string
    {
        $date = CarbonImmutable::parse($date);

        return self::DAYS[$date->dayOfWeek].', '.self::date($date);
    }

    /** "2026-10" → "Oktober 2026" */
    public static function month(string $month): string
    {
        return self::MONTHS_LONG[(int) substr($month, 5, 2) - 1].' '.substr($month, 0, 4);
    }

    /** Indeks 0..11 → "Jan".."Des" */
    public static function monthShort(int $index): string
    {
        return self::MONTHS[$index];
    }
}
