<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\HouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rumah. Aktif/kosong tidak disimpan di sini: rumah aktif pada suatu tanggal
 * bila ada periode penghunian (Occupancy) yang mencakup tanggal itu.
 */
#[Fillable(['block', 'number', 'notes'])]
class House extends Model
{
    /** @use HasFactory<HouseFactory> */
    use BelongsToTenant, HasFactory;

    protected static function booted(): void
    {
        // code = "A-07", diturunkan dari blok dan nomor.
        static::saving(function (House $house): void {
            $house->block = mb_strtoupper(trim((string) $house->block));
            $house->number = trim((string) $house->number);
            $house->code = $house->block.'-'.$house->number;
        });
    }

    /**
     * @return HasMany<Occupancy, $this>
     */
    public function occupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class);
    }

    public function occupancyOn(CarbonInterface|string $date): ?Occupancy
    {
        return $this->occupancies()->activeOn($date)->first();
    }
}
