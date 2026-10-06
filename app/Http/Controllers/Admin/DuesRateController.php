<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDuesRateRequest;
use App\Models\DuesRate;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Tarif harian jimpitan (F-11). Tarif tidak diubah di tempat: perubahan tarif
 * selalu berupa baris baru dengan tanggal berlaku, sehingga riwayatnya tersimpan.
 */
class DuesRateController extends Controller
{
    public function store(StoreDuesRateRequest $request, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit): void {
            $rate = DuesRate::query()->create([
                'dues_type_id' => $request->duesType()->getKey(),
                'amount' => $request->integer('amount'),
                'effective_from' => $request->string('effective_from')->toString(),
            ]);

            $audit->record('dues_rate.created', $rate, newValues: [
                'amount' => $rate->amount,
                'effective_from' => $rate->effective_from->toDateString(),
            ]);
        });

        return redirect(TenantUrl::route('admin.settings'))->with('status', 'Tarif baru tersimpan.');
    }
}
