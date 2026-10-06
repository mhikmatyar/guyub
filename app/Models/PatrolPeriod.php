<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\PatrolPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Periode jadwal ronda (rotasi 3 bulanan).
 */
#[Fillable(['starts_on', 'ends_on', 'is_active'])]
class PatrolPeriod extends Model
{
    /** @use HasFactory<PatrolPeriodFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PatrolGroup, $this>
     */
    public function groups(): HasMany
    {
        return $this->hasMany(PatrolGroup::class);
    }
}
