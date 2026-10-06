<?php

namespace App\Support;

/**
 * Penulisan blok dan nomor rumah yang seragam, dipakai form admin dan import.
 */
class HouseCode
{
    public const PATTERN = '/^[A-Z0-9]+$/';

    public const MAX_LENGTH = 10;

    /** "a " → "A" */
    public static function block(mixed $block): string
    {
        return mb_strtoupper(trim((string) $block));
    }

    /**
     * Nomor yang murni angka dijadikan dua digit ("7", "007" → "07") supaya A-7 dan A-07
     * tidak menjadi dua rumah berbeda; nomor berhuruf ("12a" → "12A") dibiarkan.
     */
    public static function number(mixed $number): string
    {
        $number = mb_strtoupper(trim((string) $number));

        if ($number !== '' && ctype_digit($number)) {
            return str_pad(ltrim($number, '0'), 2, '0', STR_PAD_LEFT);
        }

        return $number;
    }

    public static function code(string $block, string $number): string
    {
        return $block.'-'.$number;
    }

    public static function isValidPart(string $value): bool
    {
        return $value !== '' && mb_strlen($value) <= self::MAX_LENGTH && preg_match(self::PATTERN, $value) === 1;
    }
}
