<?php

namespace App\Services\Cash;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\CashTransaction;
use Carbon\CarbonImmutable;

/**
 * Satu baris buku kas: Tanggal · Keterangan · Masuk · Keluar · Saldo.
 */
final readonly class CashLedgerEntry
{
    public function __construct(
        public int $transactionId,
        public CarbonImmutable $date,
        public string $description,
        public CashKind $kind,
        public int $in,
        public int $out,
        public int $balanceAfter,
        public ?int $expenseCategoryId = null,
        public ?int $loanId = null,
        public ?int $patrolSessionId = null,
    ) {}

    public static function fromTransaction(CashTransaction $transaction, int $balanceAfter): self
    {
        $isIn = $transaction->direction === CashDirection::In;

        return new self(
            transactionId: $transaction->getKey(),
            date: CarbonImmutable::parse($transaction->date)->startOfDay(),
            description: $transaction->description,
            kind: $transaction->kind,
            in: $isIn ? $transaction->amount : 0,
            out: $isIn ? 0 : $transaction->amount,
            balanceAfter: $balanceAfter,
            expenseCategoryId: $transaction->expense_category_id,
            loanId: $transaction->loan_id,
            patrolSessionId: $transaction->patrol_session_id,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'transaction_id' => $this->transactionId,
            'date' => $this->date->toDateString(),
            'description' => $this->description,
            'kind' => $this->kind->value,
            'in' => $this->in,
            'out' => $this->out,
            'balance_after' => $this->balanceAfter,
            'expense_category_id' => $this->expenseCategoryId,
            'loan_id' => $this->loanId,
            'patrol_session_id' => $this->patrolSessionId,
        ];
    }
}
