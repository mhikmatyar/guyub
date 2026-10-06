<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
    public const DEFAULTS = ['Pembangunan fasum', 'Pengembalian pinjaman', 'Konsumsi ronda', 'Lainnya'];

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
}
