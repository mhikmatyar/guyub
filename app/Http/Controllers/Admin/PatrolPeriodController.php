<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePatrolPeriodRequest;
use App\Models\PatrolPeriod;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;

/**
 * Periode jadwal ronda (F-03): rentang tanggal berlakunya satu susunan kelompok.
 */
class PatrolPeriodController extends Controller
{
    public function store(SavePatrolPeriodRequest $request): RedirectResponse
    {
        $period = PatrolPeriod::query()->create([
            ...$request->safe()->only(['starts_on', 'ends_on']),
            'is_active' => true,
        ]);

        return redirect(TenantUrl::route('admin.patrol-groups.index', ['periode' => $period->id]))
            ->with('status', 'Periode jadwal tersimpan. Lanjutkan dengan menambah kelompok.');
    }

    public function update(SavePatrolPeriodRequest $request, PatrolPeriod $period): RedirectResponse
    {
        $period->update($request->safe()->only(['starts_on', 'ends_on']));

        return redirect(TenantUrl::route('admin.patrol-groups.index', ['periode' => $period->id]))
            ->with('status', 'Tanggal periode diperbarui.');
    }
}
