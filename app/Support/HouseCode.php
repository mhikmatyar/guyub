<?php

namespace App\Support;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * Penulisan blok dan nomor rumah yang seragam, dipakai form admin dan import.
 *
 * Format kode rumah diatur per perumahan (T-68, `tenants.settings.house_code_format`):
 * - `block_number` (bawaan): kode = BLOK-NOMOR, nomor angka dua digit ("A-07").
 * - `number`: kode = nomor saja tanpa nol di depan ("165"); nomor wajib unik se-perumahan dan blok
 *   hanya untuk pengelompokan, jadi blok boleh diganti tanpa mengubah kode (stiker QR tetap berlaku).
 */
class HouseCode
{
    public const PATTERN = '/^[A-Z0-9]+$/';

    public const MAX_LENGTH = 10;

    public const FORMAT_BLOCK_NUMBER = 'block_number';

    public const FORMAT_NUMBER = 'number';

    public const FORMATS = [self::FORMAT_BLOCK_NUMBER, self::FORMAT_NUMBER];

    public const SETTINGS_KEY = 'house_code_format';

    /** "a " → "A" */
    public static function block(mixed $block): string
    {
        return mb_strtoupper(trim((string) $block));
    }

    /**
     * Nomor yang murni angka diseragamkan supaya "7", "07", dan "007" tidak menjadi rumah berbeda:
     * dua digit pada format blok-nomor ("07"), tanpa nol di depan pada format nomor saja ("7").
     * Nomor berhuruf ("12a" → "12A") dibiarkan.
     */
    public static function number(mixed $number, string $format = self::FORMAT_BLOCK_NUMBER): string
    {
        $number = mb_strtoupper(trim((string) $number));

        if ($number === '' || ! ctype_digit($number)) {
            return $number;
        }

        $plain = ltrim($number, '0');

        if ($format === self::FORMAT_NUMBER) {
            return $plain === '' ? '0' : $plain;
        }

        return str_pad($plain, 2, '0', STR_PAD_LEFT);
    }

    public static function code(string $block, string $number, string $format = self::FORMAT_BLOCK_NUMBER): string
    {
        return $format === self::FORMAT_NUMBER ? $number : $block.'-'.$number;
    }

    /**
     * Format kode rumah suatu perumahan; bawaan blok-nomor.
     */
    public static function formatOf(?Tenant $tenant): string
    {
        $format = $tenant?->settings[self::SETTINGS_KEY] ?? null;

        return in_array($format, self::FORMATS, true) ? $format : self::FORMAT_BLOCK_NUMBER;
    }

    /**
     * Format kode rumah perumahan yang sedang aktif.
     */
    public static function currentFormat(): string
    {
        return self::formatOf(app(TenantContext::class)->get());
    }

    public static function isValidPart(string $value): bool
    {
        return $value !== '' && mb_strlen($value) <= self::MAX_LENGTH && preg_match(self::PATTERN, $value) === 1;
    }
}
