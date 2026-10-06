<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReplaceOccupancyRequest;
use App\Http\Requests\Admin\StartOccupancyRequest;
use App\Http\Requests\Admin\UpdateResidentRequest;
use App\Models\House;
use App\Models\Occupancy;
use App\Services\OccupancyService;
use Illuminate\Http\RedirectResponse;

/**
 * Periode penghunian (F-02): isi penghuni, ganti/kosongkan, ubah data penghuni.
 */
class OccupancyController extends Controller
{
    public function __construct(private readonly OccupancyService $occupancies) {}

    /**
     * Isi penghuni di rumah yang sedang kosong.
     */
    public function store(StartOccupancyRequest $request, House $house): RedirectResponse
    {
        $occupancy = $this->occupancies->start($house, $request->safe()->only(['resident_name', 'phone', 'starts_on']));

        return back()->with('status', "{$occupancy->resident_name} dicatat sebagai penghuni {$house->code}.");
    }

    /**
     * Tutup periode penghuni yang sekarang; lanjutkan dengan penghuni baru atau biarkan kosong.
     */
    public function replace(ReplaceOccupancyRequest $request, House $house): RedirectResponse
    {
        $current = $house->occupancies()->whereNull('ends_on')->latest('starts_on')->first();

        if ($current === null) {
            return back()->withErrors(['ends_on' => "Rumah {$house->code} sedang tidak berpenghuni."]);
        }

        [$closed, $started] = $this->occupancies->replace(
            $current,
            $request->string('ends_on')->toString(),
            $request->wantsNewResident() ? $request->safe()->only(['resident_name', 'phone', 'starts_on']) : null,
        );

        return back()->with('status', $started === null
            ? "Periode {$closed->resident_name} di {$house->code} ditutup. Rumah kosong sejak ".$closed->ends_on->copy()->addDay()->format('d/m/Y').'.'
            : "Penghuni {$house->code} diganti: {$closed->resident_name} keluar, {$started->resident_name} masuk.");
    }

    /**
     * Ubah nama / nomor HP penghuni.
     */
    public function update(UpdateResidentRequest $request, Occupancy $occupancy): RedirectResponse
    {
        $this->occupancies->updateResident($occupancy, $request->safe()->only(['resident_name', 'phone']));

        return back()->with('status', 'Data penghuni diperbarui.');
    }
}
