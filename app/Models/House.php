<?php

namespace App\Models;

use App\Support\HouseCode;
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
        // code diturunkan dari blok dan nomor sesuai format perumahan: "A-07" atau nomor saja "165" (T-68).
        static::saving(function (House $house): void {
            $house->block = mb_strtoupper(trim((string) $house->block));
            $house->number = trim((string) $house->number);
            $house->code = HouseCode::code($house->block, $house->number, HouseCode::currentFormat());
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'info_pin_set_at' => 'datetime',
        ];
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
