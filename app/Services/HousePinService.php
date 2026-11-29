<?php

namespace App\Services;

use App\Models\House;
use Illuminate\Support\Facades\Hash;

/**
 * PIN cek rumah untuk warga (PRD F-12). PIN asli hanya dikembalikan sekali saat dibuat;
 * yang disimpan hanya hash-nya. Penghuni baru otomatis menghapus PIN lama.
 */
class HousePinService
{
    public const LENGTH = 6;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Buat PIN baru (menggantikan yang lama). Mengembalikan PIN asli untuk ditampilkan sekali.
     */
    public function issue(House $house): string
    {
        $pin = $this->generate();

        $house->forceFill([
            'info_pin_hash' => Hash::make($pin),
            'info_pin_set_at' => now(),
        ])->save();

        $this->audit->record('house.info_pin_issued', $house, newValues: ['house' => $house->code]);

        return $pin;
    }

    /**
     * Penghuni baru masuk: PIN lama tidak berlaku lagi sampai pengurus membuat yang baru.
     */
    public function clear(House $house): void
    {
        if ($house->info_pin_hash === null) {
            return;
        }

        $house->forceFill(['info_pin_hash' => null, 'info_pin_set_at' => null])->save();
    }

    public function matches(House $house, string $pin): bool
    {
        return $house->info_pin_hash !== null && Hash::check($pin, $house->info_pin_hash);
    }

    private function generate(): string
    {
        $pin = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $pin .= (string) random_int(0, 9);
        }

        return $pin;
    }
}
