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
 * Rekap penggunaan dana per kategori (F-17): per bulan atau per rentang bulan, dengan catatan
 * kebijakan yang berlaku. Untuk bendahara dan admin.
 */
class FundUsageReportController extends Controller
{
    public function __invoke(Request $request, ReportService $reports): Response
    {
        $months = $reports->months();
        // Bawaan: bulan berjalan. Nilai di luar pembukuan diabaikan; rentang terbalik ditukar.
        $from = in_array($request->query('dari'), $months, true) ? $request->query('dari') : $months[0];
        $to = in_array($request->query('sampai'), $months, true) ? $request->query('sampai') : $from;

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return Inertia::render('Reports/FundUsage', [
            'report' => $reports->fundUsage($from, $to),
            'months' => $months,
            'backUrl' => $request->user()->hasRole(Role::Treasurer) ? TenantUrl::route('treasurer.cash') : TenantUrl::route('admin.home'),
        ]);
    }
}
