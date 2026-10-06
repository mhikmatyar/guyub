<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\PatrolMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anggota kelompok ronda.
 */
#[Fillable(['patrol_group_id', 'name', 'phone'])]
class PatrolMember extends Model
{
    /** @use HasFactory<PatrolMemberFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @return BelongsTo<PatrolGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(PatrolGroup::class, 'patrol_group_id');
    }
}
