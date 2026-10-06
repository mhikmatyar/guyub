<?php

namespace App\Models;

use App\Exceptions\InvalidOccupancyPeriodException;
use App\Exceptions\OccupancyOverlapException;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\OccupancyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Periode penghunian satu rumah oleh satu penghuni. Saldo iuran melekat di sini.
 *
 * Tanggal bersifat inklusif: penghuni dikenai kewajiban dari starts_on s.d. ends_on.
 */
#[Fillable(['house_id', 'resident_name', 'phone', 'starts_on', 'ends_on', 'opening_balance', 'opening_note'])]
class Occupancy extends Model
{
    /** @use HasFactory<OccupancyFactory> */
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
            'opening_balance' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Occupancy $occupancy): void {
            if ($occupancy->ends_on !== null && $occupancy->ends_on->lt($occupancy->starts_on)) {
                throw new InvalidOccupancyPeriodException;
            }

            if ($occupancy->overlapsAnotherPeriod()) {
                throw new OccupancyOverlapException;
            }
        });
    }

    /**
     * @return BelongsTo<House, $this>
     */
    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    /**
     * Periode yang mencakup tanggal tertentu.
     *
     * @param  Builder<Occupancy>  $query
     */
    #[Scope]
    protected function activeOn(Builder $query, CarbonInterface|string $date): void
    {
        $date = Carbon::parse($date)->toDateString();

        $query
            ->whereDate('starts_on', '<=', $date)
            ->where(fn (Builder $inner) => $inner->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date));
    }

    public function isActiveOn(CarbonInterface|string $date): bool
    {
        $date = Carbon::parse($date)->startOfDay();

        return $this->starts_on->lte($date) && ($this->ends_on === null || $this->ends_on->gte($date));
    }

    private function overlapsAnotherPeriod(): bool
    {
        return static::query()
            ->where('house_id', $this->house_id)
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()))
            // Periode lain mulai sebelum periode ini berakhir...
            ->when(
                $this->ends_on !== null,
                fn (Builder $query) => $query->whereDate('starts_on', '<=', $this->ends_on->toDateString()),
            )
            // ...dan belum berakhir saat periode ini mulai.
            ->where(fn (Builder $query) => $query
                ->whereNull('ends_on')
                ->orWhereDate('ends_on', '>=', $this->starts_on->toDateString()))
            ->exists();
    }
}
