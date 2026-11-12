<?php

namespace App\Services;

use App\Models\House;
use App\Models\Tenant;
use App\Support\HouseCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ganti format kode rumah perumahan (T-68): blok-nomor ("A-07") ↔ nomor saja ("165").
 *
 * Kode semua rumah dihitung ulang dalam satu transaksi. Ke format nomor saja ditolak bila ada nomor
 * yang dipakai lebih dari satu rumah (mis. 12 di Blok 1 dan Blok 2), karena kode harus unik.
 * Data lain merujuk rumah lewat id, jadi riwayat setoran dan saldo tidak berubah.
 */
class HouseCodeFormatService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Mengembalikan false bila formatnya tidak berubah.
     *
     * @throws ValidationException bila ada nomor kembar untuk format nomor saja
     */
    public function change(Tenant $tenant, string $format): bool
    {
        $old = HouseCode::formatOf($tenant);

        if ($old === $format) {
            return false;
        }

        $houses = House::query()->orderBy('id')->get();
        $planned = $houses->mapWithKeys(fn (House $house) => [
            $house->id => HouseCode::number($house->number, $format),
        ]);

        if ($format === HouseCode::FORMAT_NUMBER) {
            $this->ensureUniqueNumbers($houses, $planned->all());
        }

        DB::transaction(function () use ($tenant, $format, $old, $houses, $planned): void {
            // Format disimpan dulu: kode dihitung ulang oleh model memakai format perumahan aktif.
            $tenant->mergeSettings([HouseCode::SETTINGS_KEY => $format])->save();

            foreach ($houses as $house) {
                $house->number = $planned[$house->id];
                $house->save();
            }

            $this->audit->record('tenant.house_code_format_changed', $tenant, [HouseCode::SETTINGS_KEY => $old], [HouseCode::SETTINGS_KEY => $format]);
        });

        return true;
    }

    /**
     * @param  Collection<int, House>  $houses
     * @param  array<int, string>  $numbers  id rumah → nomor baru
     *
     * @throws ValidationException
     */
    private function ensureUniqueNumbers(Collection $houses, array $numbers): void
    {
        $duplicates = $houses
            ->groupBy(fn (House $house) => $numbers[$house->id])
            ->filter(fn ($group) => $group->count() > 1)
            ->sortKeys(SORT_NATURAL);

        if ($duplicates->isEmpty()) {
            return;
        }

        $examples = $duplicates
            ->take(5)
            ->map(fn ($group, $number) => $number.' ('.$group->map(fn (House $house) => 'Blok '.$house->block)->implode(', ').')')
            ->implode('; ');
        $more = $duplicates->count() > 5 ? sprintf(' dan %d nomor lain', $duplicates->count() - 5) : '';

        throw ValidationException::withMessages([
            'format' => "Belum bisa memakai nomor saja: ada nomor rumah yang kembar, yaitu {$examples}{$more}. Ubah dulu nomornya supaya tidak ada yang sama.",
        ]);
    }
}
