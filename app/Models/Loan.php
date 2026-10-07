<?php

namespace App\Models;

use App\Enums\CashKind;
use App\Enums\LoanStatus;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pinjaman kas jimpitan dari kas lain (mis. Kas Bapak-bapak untuk gapura).
 * disbursed_to_cash = true bila uangnya masuk ke kas jimpitan.
 */
#[Fillable([
    'lender_name',
    'purpose',
    'purpose_category_id',
    'principal',
    'borrowed_on',
    'disbursed_to_cash',
    'status',
    'note',
    'client_uuid',
])]
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => LoanStatus::Active->value,
        'disbursed_to_cash' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'principal' => 'integer',
            'borrowed_on' => 'date',
            'disbursed_to_cash' => 'boolean',
            'status' => LoanStatus::class,
        ];
    }

    /**
     * Kategori keperluan pinjaman; dipakai rekap penggunaan dana.
     *
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function purposeCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'purpose_category_id');
    }

    /**
     * @return HasMany<CashTransaction, $this>
     */
    public function cashTransactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class);
    }

    /**
     * @return HasMany<CashTransaction, $this>
     */
    public function repayments(): HasMany
    {
        return $this->cashTransactions()->where('kind', CashKind::LoanRepayment);
    }
}
