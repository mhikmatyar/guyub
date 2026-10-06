<?php

namespace App\Models;

use App\Enums\PatrolSessionStatus;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\PatrolSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sesi ronda: satu malam per perumahan. `date` = tanggal malam dimulainya ronda.
 * Setelah berstatus confirmed, sesi terkunci; perubahan hanya lewat koreksi + audit.
 */
#[Fillable([
    'date',
    'patrol_group_id',
    'status',
    'recorded_total',
    'received_amount',
    'difference',
    'difference_note',
    'no_session_reason',
    'submitted_at',
    'confirmed_by',
    'confirmed_at',
    'cash_transaction_id',
])]
class PatrolSession extends Model
{
    /** @use HasFactory<PatrolSessionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => PatrolSessionStatus::Open->value,
        'recorded_total' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'status' => PatrolSessionStatus::class,
            'recorded_total' => 'integer',
            'received_amount' => 'integer',
            'difference' => 'integer',
            'submitted_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PatrolGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(PatrolGroup::class, 'patrol_group_id');
    }

    /**
     * Anggota yang hadir malam itu.
     *
     * @return BelongsToMany<PatrolMember, $this>
     */
    public function attendees(): BelongsToMany
    {
        // Termasuk anggota yang sudah dihapus dari kelompok: riwayat kehadiran tidak berubah.
        return $this->belongsToMany(PatrolMember::class, 'session_attendances')->withTrashed();
    }

    /**
     * @return HasMany<Contribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isLocked(): bool
    {
        return $this->status === PatrolSessionStatus::Confirmed;
    }
}
