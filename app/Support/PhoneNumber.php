<?php

namespace App\Support;

/**
 * Nomor HP Indonesia disimpan dalam bentuk lokal: 08xxxxxxxxxx.
 */
class PhoneNumber
{
    /**
     * "+62 812-3456-7890", "62812…", "812…" → "081234567890". Selain itu: hanya angkanya.
     */
    public static function normalize(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        if (str_starts_with($digits, '8')) {
            return '0'.$digits;
        }

        return $digits;
    }
}
