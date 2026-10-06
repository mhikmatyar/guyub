<?php

namespace App\Services\Cash;

use App\Enums\CashKind;
use Carbon\CarbonImmutable;

/**
 * Ringkasan kas per jenis transaksi untuk satu rentang tanggal.
 *
 * Pemasukan jimpitan warga hanya setoran ronda + setoran langsung. Pinjaman masuk
 * dan pengembalian pinjaman dipisah (PRD F-20), begitu juga saldo awal dan koreksi.
 */
final readonly class CashSummary
{
    public int $jimpitanIncome;

    public int $totalIn;

    public int $totalOut;

    public int $closingBalance;

    /**
     * @param  array<string, int>  $inByKind  total masuk per nilai CashKind
     * @param  array<string, int>  $outByKind  total keluar per nilai CashKind
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public int $openingBalance,
        private array $inByKind,
        private array $outByKind,
    ) {
        $this->jimpitanIncome = $this->in(CashKind::PatrolDeposit) + $this->in(CashKind::DirectDeposit);
        $this->totalIn = array_sum($inByKind);
        $this->totalOut = array_sum($outByKind);
        $this->closingBalance = $openingBalance + $this->totalIn - $this->totalOut;
    }

    public function in(CashKind $kind): int
    {
        return $this->inByKind[$kind->value] ?? 0;
    }

    public function out(CashKind $kind): int
    {
        return $this->outByKind[$kind->value] ?? 0;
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
            'jimpitan_income' => $this->jimpitanIncome,
            'patrol_deposits' => $this->in(CashKind::PatrolDeposit),
            'direct_deposits' => $this->in(CashKind::DirectDeposit),
            'opening_entries' => $this->in(CashKind::OpeningBalance),
            'loan_disbursements' => $this->in(CashKind::LoanDisbursement),
            'expenses' => $this->out(CashKind::Expense),
            'loan_repayments' => $this->out(CashKind::LoanRepayment),
            'corrections_in' => $this->in(CashKind::Correction),
            'corrections_out' => $this->out(CashKind::Correction),
        ];
    }
}
