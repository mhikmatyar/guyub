<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\PolicyNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan kebijakan alokasi dana, tampil di laporan. Riwayat = catatan-catatan sebelumnya.
 */
#[Fillable(['body', 'effective_from'])]
class PolicyNote extends Model
{
    /** @use HasFactory<PolicyNoteFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
        ];
    }
}
