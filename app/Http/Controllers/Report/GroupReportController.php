<?php

namespace App\Http\Controllers\Report;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\PatrolPeriod;
use App\Services\PatrolGroupRecapService;
use App\Services\ReportService;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rekap aktivitas per kelompok ronda (F-14) untuk satu periode jadwal. Untuk bendahara dan admin.
 */
class GroupReportController extends Controller
{
    public function __invoke(Request $request, PatrolGroupRecapService $recap, ReportService $reports): Response
    {
        // Periode yang diminta (milik perumahan ini); selain itu periode aktif.
        $requested = $request->query('periode');
        $period = (is_numeric($requested) ? PatrolPeriod::query()->find((int) $requested) : null) ?? $recap->defaultPeriod();

        return Inertia::render('Reports/Groups', [
            'report' => $period === null ? null : $recap->recap($period),
            'periods' => $recap->periods(),
            // Untuk tab laporan lain (kas, penghuni, …) yang berbasis bulan.
            'month' => $reports->months()[0],
            'backUrl' => $request->user()->hasRole(Role::Treasurer) ? TenantUrl::route('treasurer.cash') : TenantUrl::route('admin.home'),
        ]);
    }
}
