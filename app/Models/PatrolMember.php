<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\PatrolMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Anggota kelompok ronda. Dihapus secara lunak bila sudah pernah hadir di sesi ronda,
 * supaya catatan kehadiran lama tetap bisa ditampilkan.
 */
#[Fillable(['patrol_group_id', 'name', 'phone'])]
class PatrolMember extends Model
{
    /** @use HasFactory<PatrolMemberFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<PatrolGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(PatrolGroup::class, 'patrol_group_id');
    }

    /**
     * Sesi ronda yang dihadiri anggota ini.
     *
     * @return BelongsToMany<PatrolSession, $this>
     */
    public function attendedSessions(): BelongsToMany
    {
        return $this->belongsToMany(PatrolSession::class, 'session_attendances');
    }
}
