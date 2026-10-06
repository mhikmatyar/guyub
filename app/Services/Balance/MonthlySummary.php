<?php

namespace App\Services\Balance;

use App\Enums\BalanceStatus;
use App\Enums\DayStatus;

/**
 * Ringkasan iuran satu penghuni untuk satu bulan (PRD F-09).
 *
 * closingBalance = openingBalance + contributed − obligation,
 * dan openingBalance = saldo akhir bulan sebelumnya.
 */
final readonly class MonthlySummary
{
    public int $closingBalance;

    public BalanceStatus $status;

    public int $paidDays;

    public int $coveredDays;

    public int $arrearsDays;

    public int $activeDays;

    /**
     * @param  string  $month  "YYYY-MM"
     * @param  list<DayEntry>  $days  satu entri per hari kalender dalam bulan itu
     */
    public function __construct(
        public int $occupancyId,
        public string $month,
        public int $openingBalance,
        public int $contributed,
        public int $obligation,
        public array $days,
    ) {
        $this->closingBalance = $openingBalance + $contributed - $obligation;
        $this->status = BalanceStatus::fromBalance($this->closingBalance);
        $this->paidDays = $this->count(DayStatus::Paid);
        $this->coveredDays = $this->count(DayStatus::Covered);
        $this->arrearsDays = $this->count(DayStatus::Arrears);
        $this->activeDays = count(array_filter($days, fn (DayEntry $day) => $day->active));
    }

    private function count(DayStatus $status): int
    {
        return count(array_filter($this->days, fn (DayEntry $day) => $day->status === $status));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $withDays = true): array
    {
        $summary = [
            'occupancy_id' => $this->occupancyId,
            'month' => $this->month,
            'opening_balance' => $this->openingBalance,
            'contributed' => $this->contributed,
            'obligation' => $this->obligation,
            'closing_balance' => $this->closingBalance,
            'status' => $this->status->value,
            'paid_days' => $this->paidDays,
            'covered_days' => $this->coveredDays,
            'arrears_days' => $this->arrearsDays,
            'active_days' => $this->activeDays,
        ];

        if ($withDays) {
            $summary['days'] = array_map(fn (DayEntry $day) => $day->toArray(), $this->days);
        }

        return $summary;
    }
}
