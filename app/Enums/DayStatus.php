<?php

namespace App\Enums;

/**
 * Klasifikasi satu hari dalam buku iuran penghuni (PRD §3).
 */
enum DayStatus: string
{
    /** Ada setoran > 0 pada hari itu. */
    case Paid = 'paid';

    /** Tanpa setoran, saldo setelah kewajiban hari itu masih ≥ 0. Tidak perlu ditagih. */
    case Covered = 'covered';

    /** Tanpa setoran, saldo setelah kewajiban hari itu < 0. Perlu ditagih. */
    case Arrears = 'arrears';

    /** Tidak ada kewajiban: belum masuk, sudah keluar, atau sebelum tanggal mulai pakai. */
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Setor',
            self::Covered => 'Kosong tertutup saldo',
            self::Arrears => 'Kosong menunggak',
            self::Inactive => 'Tidak aktif',
        };
    }
}
