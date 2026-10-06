<?php

namespace App\Models;

use App\Enums\ContributionSource;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\ContributionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Setoran satu penghuni pada satu tanggal. Nominal rupiah (bilangan bulat, ≥ 0);
 * nilai 0 berarti wadah kosong dan tetap dicatat.
 */
#[Fillable([
    'occupancy_id',
    'house_id',
    'dues_type_id',
    'date',
    'amount',
    'source',
    'patrol_session_id',
    'client_uuid',
    'note',
])]
class Contribution extends Model
{
    /** @use HasFactory<ContributionFactory> */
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
            'amount' => 'integer',
            'source' => ContributionSource::class,
        ];
    }

    /**
     * @return BelongsTo<Occupancy, $this>
     */
    public function occupancy(): BelongsTo
    {
        return $this->belongsTo(Occupancy::class);
    }

    /**
     * @return BelongsTo<House, $this>
     */
    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    /**
     * @return BelongsTo<DuesType, $this>
     */
    public function duesType(): BelongsTo
    {
        return $this->belongsTo(DuesType::class);
    }

    /**
     * @return BelongsTo<PatrolSession, $this>
     */
    public function patrolSession(): BelongsTo
    {
        return $this->belongsTo(PatrolSession::class);
    }

    /**
     * Pencatat: pengurus (User) atau akun kelompok (PatrolGroup).
     *
     * @return MorphTo<Model, $this>
     */
    public function recordedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
