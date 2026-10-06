<?php

namespace App\Enums;

/**
 * Status saldo penghuni. Nilainya dipakai juga oleh komponen BalanceBadge di frontend.
 */
enum BalanceStatus: string
{
    case Overpaid = 'overpaid';
    case Settled = 'settled';
    case Arrears = 'arrears';

    public static function fromBalance(int $balance): self
    {
        return match (true) {
            $balance > 0 => self::Overpaid,
            $balance < 0 => self::Arrears,
            default => self::Settled,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Overpaid => 'Lebih bayar',
            self::Settled => 'Lunas',
            self::Arrears => 'Menunggak',
        };
    }
}
