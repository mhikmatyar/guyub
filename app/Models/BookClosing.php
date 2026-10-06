<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\BookClosingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tutup buku satu bulan (month = "YYYY-MM"). Laporan bulan tertutup membaca `snapshot`.
 */
#[Fillable(['month', 'closed_by', 'closed_at', 'revised_at', 'snapshot'])]
class BookClosing extends Model
{
    /** @use HasFactory<BookClosingFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'revised_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isRevised(): bool
    {
        return $this->revised_at !== null;
    }
}
