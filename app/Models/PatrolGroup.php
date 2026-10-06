<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Kelompok ronda. Satu akun bersama per kelompok (kelompok + PIN), login lewat guard `patrol`
 * (lihat App\Support\PatrolAccess). weekday: 0 = Minggu .. 6 = Sabtu.
 */
#[Fillable(['patrol_period_id', 'number', 'weekday', 'pin_hash', 'display_name'])]
#[Hidden(['pin_hash'])]
class PatrolGroup extends Authenticatable
{
    /** @use HasFactory<PatrolGroupFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Kolom yang dipakai guard sebagai "password".
     *
     * @var string
     */
    protected $authPasswordName = 'pin_hash';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'weekday' => 'integer',
            'pin_hash' => 'hashed',
        ];
    }

    /**
     * @return BelongsTo<PatrolPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PatrolPeriod::class, 'patrol_period_id');
    }

    /**
     * @return HasMany<PatrolMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(PatrolMember::class);
    }

    /**
     * @return HasMany<PatrolSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(PatrolSession::class);
    }
}
