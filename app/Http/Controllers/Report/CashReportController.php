<?php

namespace App\Http\Controllers\Report;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Laporan kas bulanan format buku kas bendahara (F-09; mockup v2 L1). Untuk bendahara dan admin.
 */
class CashReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /**
     * /laporan/kas tanpa bulan: buka bulan berjalan.
     */
    public function index(): RedirectResponse
    {
        return redirect(TenantUrl::route('reports.cash', ['month' => $this->reports->months()[0]]));
    }

    public function show(Request $request, string $month): Response
    {
        $months = $this->reports->months();

        // Bulan di luar pembukuan (sebelum mulai pakai / belum tiba) tidak punya laporan.
        abort_unless(in_array($month, $months, true), 404, 'Laporan bulan itu tidak tersedia.');

        return Inertia::render('Reports/Cash', [
            'report' => $this->reports->cashMonthly($month),
            'months' => $months,
            'signers' => [
                // Nama bendahara untuk kolom tanda tangan; Ketua RT diisi tangan.
                'treasurer' => User::query()->where('is_active', true)->get()->first(fn (User $user) => $user->hasRole(Role::Treasurer))?->name,
            ],
            'backUrl' => $request->user()->hasRole(Role::Treasurer)
                ? TenantUrl::route('treasurer.cash', ['bulan' => $month])
                : TenantUrl::route('admin.home'),
        ]);
    }
}
