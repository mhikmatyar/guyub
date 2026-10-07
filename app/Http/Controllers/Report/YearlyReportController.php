<?php

namespace App\Http\Controllers\Report;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Laporan tahunan: kas tahunan + matriks 12 bulan per penghuni (F-09). Untuk bendahara dan admin.
 */
class YearlyReportController extends Controller
{
    public function __invoke(Request $request, ReportService $reports, string $year): Response
    {
        $years = $reports->years();

        // Tahun di luar pembukuan tidak punya laporan.
        abort_unless(in_array((int) $year, $years, true), 404, 'Laporan tahun itu tidak tersedia.');

        return Inertia::render('Reports/Yearly', [
            'report' => $reports->yearly((int) $year, $request->query('blok')),
            'years' => $years,
            // Bulan terakhir tahun itu yang punya laporan: tujuan tab laporan bulanan.
            'tabMonth' => collect($reports->months())->first(fn (string $month) => str_starts_with($month, $year)),
            'backUrl' => $request->user()->hasRole(Role::Treasurer) ? TenantUrl::route('treasurer.cash') : TenantUrl::route('admin.home'),
        ]);
    }
}
