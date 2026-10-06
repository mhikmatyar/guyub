<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\DuesRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tarif iuran dengan tanggal mulai berlaku. Nominal dalam rupiah (bilangan bulat).
 */
#[Fillable(['dues_type_id', 'amount', 'effective_from'])]
class DuesRate extends Model
{
    /** @use HasFactory<DuesRateFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'effective_from' => 'date',
        ];
    }

    /**
     * @return BelongsTo<DuesType, $this>
     */
    public function duesType(): BelongsTo
    {
        return $this->belongsTo(DuesType::class);
    }
}
