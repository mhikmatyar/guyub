<?php

namespace App\Models;

use App\Enums\DuesPeriod;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\DuesTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jenis iuran (jimpitan, kas bulanan, sampah).
 */
#[Fillable(['code', 'name', 'period', 'is_active'])]
class DuesType extends Model
{
    /** @use HasFactory<DuesTypeFactory> */
    use BelongsToTenant, HasFactory;

    public const JIMPITAN = 'jimpitan';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => DuesPeriod::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<DuesRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(DuesRate::class);
    }
}
