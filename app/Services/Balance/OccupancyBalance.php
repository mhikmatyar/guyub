<?php

namespace App\Services\Balance;

use App\Enums\BalanceStatus;
use Carbon\CarbonImmutable;

/**
 * Saldo satu penghuni per suatu tanggal. Semua nominal dalam rupiah (bilangan bulat).
 *
 * balance = openingBalance + contributed − obligation
 */
final readonly class OccupancyBalance
{
    public int $balance;

    public BalanceStatus $status;

    public function __construct(
        public int $occupancyId,
        public CarbonImmutable $asOf,
        public int $openingBalance,
        public int $contributed,
        public int $obligation,
        public int $activeDays,
    ) {
        $this->balance = $openingBalance + $contributed - $obligation;
        $this->status = BalanceStatus::fromBalance($this->balance);
    }

    /**
     * Besar tunggakan sebagai angka positif (0 bila tidak menunggak).
     */
    public function arrears(): int
    {
        return $this->balance < 0 ? -$this->balance : 0;
    }

    /**
     * @return array{occupancy_id: int, as_of: string, opening_balance: int, contributed: int, obligation: int, active_days: int, balance: int, status: string}
     */
    public function toArray(): array
    {
        return [
            'occupancy_id' => $this->occupancyId,
            'as_of' => $this->asOf->toDateString(),
            'opening_balance' => $this->openingBalance,
            'contributed' => $this->contributed,
            'obligation' => $this->obligation,
            'active_days' => $this->activeDays,
            'balance' => $this->balance,
            'status' => $this->status->value,
        ];
    }
}
