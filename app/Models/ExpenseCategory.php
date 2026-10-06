<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori pengeluaran kas (Pembangunan fasum, Pengembalian pinjaman, Konsumsi ronda, Lainnya).
 */
#[Fillable(['name', 'is_active', 'sort'])]
class ExpenseCategory extends Model
{
    /** @use HasFactory<ExpenseCategoryFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Kategori bawaan saat perumahan dibuat.
     *
     * @var list<string>
     */
    public const DEFAULTS = ['Pembangunan fasum', self::LOAN_REPAYMENT, 'Konsumsi ronda', 'Lainnya'];

    /**
     * Kategori bawaan untuk cicilan pinjaman antar kas (F-20). Dipakai sistem, jadi
     * tidak boleh diganti namanya atau dinonaktifkan.
     */
    public const LOAN_REPAYMENT = 'Pengembalian pinjaman';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return HasMany<CashTransaction, $this>
     */
    public function cashTransactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class);
    }
}
