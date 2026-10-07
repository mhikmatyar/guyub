<?php

namespace App\Models;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\CashTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris buku kas. Nominal rupiah selalu > 0; arah ditentukan `direction`.
 */
#[Fillable([
    'date',
    'direction',
    'amount',
    'kind',
    'expense_category_id',
    'loan_id',
    'patrol_session_id',
    'contribution_id',
    'description',
    'receipt_path',
    'client_uuid',
    'recorded_by',
])]
class CashTransaction extends Model
{
    /** @use HasFactory<CashTransactionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'direction' => CashDirection::class,
            'amount' => 'integer',
            'kind' => CashKind::class,
        ];
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return BelongsTo<PatrolSession, $this>
     */
    public function patrolSession(): BelongsTo
    {
        return $this->belongsTo(PatrolSession::class);
    }

    /**
     * @return BelongsTo<Contribution, $this>
     */
    public function contribution(): BelongsTo
    {
        return $this->belongsTo(Contribution::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
