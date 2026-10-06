<?php

namespace App\Support;

/**
 * Nama hari untuk kolom `weekday` (0 = Minggu .. 6 = Sabtu).
 */
class Weekday
{
    private const LABELS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public static function label(int $weekday): string
    {
        return self::LABELS[$weekday] ?? '';
    }
}
