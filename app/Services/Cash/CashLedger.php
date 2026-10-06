<?php

namespace App\Services\Cash;

use Carbon\CarbonImmutable;

/**
 * Buku kas untuk satu rentang tanggal.
 *
 * closingBalance = openingBalance + totalIn − totalOut,
 * dan openingBalance = saldo kas di akhir hari sebelum $from.
 */
final readonly class CashLedger
{
    public int $totalIn;

    public int $totalOut;

    public int $closingBalance;

    /**
     * @param  list<CashLedgerEntry>  $entries  urut tanggal, lalu waktu catat
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public int $openingBalance,
        public array $entries,
    ) {
        $this->totalIn = array_sum(array_map(fn (CashLedgerEntry $entry) => $entry->in, $entries));
        $this->totalOut = array_sum(array_map(fn (CashLedgerEntry $entry) => $entry->out, $entries));
        $this->closingBalance = $openingBalance + $this->totalIn - $this->totalOut;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'opening_balance' => $this->openingBalance,
            'total_in' => $this->totalIn,
            'total_out' => $this->totalOut,
            'closing_balance' => $this->closingBalance,
            'entries' => array_map(fn (CashLedgerEntry $entry) => $entry->toArray(), $this->entries),
        ];
    }
}
