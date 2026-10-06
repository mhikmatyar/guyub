<?php

namespace App\Services\Balance;

use App\Enums\DayStatus;
use Carbon\CarbonImmutable;

/**
 * Satu hari dalam buku iuran penghuni. Semua nominal dalam rupiah (bilangan bulat).
 */
final readonly class DayEntry
{
    public function __construct(
        public CarbonImmutable $date,
        public bool $active,
        public int $obligation,
        public int $contributed,
        public int $balanceAfter,
        public DayStatus $status,
    ) {}

    /**
     * @return array{date: string, active: bool, obligation: int, contributed: int, balance_after: int, status: string}
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date->toDateString(),
            'active' => $this->active,
            'obligation' => $this->obligation,
            'contributed' => $this->contributed,
            'balance_after' => $this->balanceAfter,
            'status' => $this->status->value,
        ];
    }
}
