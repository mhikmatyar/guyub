<?php

namespace App\Http\Controllers\Report;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\House;
use App\Services\ReportService;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rekap penghuni bulanan, rincian per rumah, dan rekap harian (F-09). Untuk bendahara dan admin.
 */
class ResidentReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request, string $month): Response
    {
        return Inertia::render('Reports/Residents', [
            'report' => $this->reports->residentMonthly($this->month($month), $request->query('blok')),
            'months' => $this->reports->months(),
            'backUrl' => $this->backUrl($request),
        ]);
    }

    public function show(Request $request, string $month, House $house): Response
    {
        return Inertia::render('Reports/ResidentDetail', [
            'report' => $this->reports->residentDetail($this->month($month), $house),
            'months' => $this->reports->months(),
            'backUrl' => TenantUrl::route('reports.residents', ['month' => $month]),
        ]);
    }

    public function daily(Request $request, string $month): Response
    {
        return Inertia::render('Reports/Daily', [
            'report' => $this->reports->daily($this->month($month)),
            'months' => $this->reports->months(),
            'backUrl' => $this->backUrl($request),
        ]);
    }

    /**
     * Bulan di luar pembukuan (sebelum mulai pakai / belum tiba) tidak punya laporan.
     */
    private function month(string $month): string
    {
        abort_unless(in_array($month, $this->reports->months(), true), 404, 'Laporan bulan itu tidak tersedia.');

        return $month;
    }

    private function backUrl(Request $request): string
    {
        return $request->user()->hasRole(Role::Treasurer) ? TenantUrl::route('treasurer.cash') : TenantUrl::route('admin.home');
    }
}
