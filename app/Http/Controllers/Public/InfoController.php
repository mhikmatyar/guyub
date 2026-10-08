<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\PublicInfoService;
use App\Services\ReportPdfService;
use App\Support\PublicInfoAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Halaman info kas untuk warga (PRD F-12): tanpa login, lewat link khusus perumahan,
 * opsional dilindungi kode akses. Hanya total kas; tidak ada data per rumah.
 */
class InfoController extends Controller
{
    /** Percobaan kode: 5 kali salah per 5 menit per perumahan + IP. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 300;

    public function __construct(
        private readonly PublicInfoService $info,
        private readonly TenantContext $context,
    ) {}

    public function show(Request $request, ?string $month = null): Response|RedirectResponse
    {
        if (! PublicInfoAccess::allows($request, $this->context->require())) {
            // Selalu lewat satu alamat supaya form kode tidak bergantung pada bulan.
            return $month === null ? Inertia::render('Public/InfoLocked') : redirect(TenantUrl::route('public.info'));
        }

        $months = $this->info->months();
        abort_unless($month === null || in_array($month, $months, true), 404, 'Info kas bulan itu belum tersedia.');
        $month ??= $months[0] ?? null;

        return Inertia::render('Public/Info', [
            'months' => $months,
            'overview' => $month === null ? null : $this->info->overview($month),
            'lastDaily' => $this->info->lastDaily(),
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $tenant = $this->context->require();
        $home = redirect(TenantUrl::route('public.info'));

        if (! PublicInfoAccess::isProtected($tenant)) {
            return $home;
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:'.PublicInfoAccess::MAX_LENGTH]], [], ['code' => 'kode akses']);
        $key = "info-code|{$tenant->getKey()}|{$request->ip()}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            throw ValidationException::withMessages(['code' => "Terlalu banyak percobaan. Coba lagi dalam {$minutes} menit."]);
        }

        if (! Hash::check($data['code'], $tenant->public_access_code)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['code' => 'Kode akses salah. Tanyakan ke pengurus.']);
        }

        RateLimiter::clear($key);

        return $home->withCookie(PublicInfoAccess::cookie($tenant));
    }

    /**
     * Unduh laporan kas bulan itu (PDF). Keterangan setoran langsung tidak menyebut rumah.
     */
    public function pdf(Request $request, ReportPdfService $pdf, string $month): HttpResponse
    {
        if (! PublicInfoAccess::allows($request, $this->context->require())) {
            return redirect(TenantUrl::route('public.info'));
        }

        abort_unless(in_array($month, $this->info->months(), true), 404, 'Info kas bulan itu belum tersedia.');

        return $pdf->download('reports.pdf.cash', [
            'report' => $this->info->cashReport($month),
            'treasurer' => $pdf->treasurerName(),
        ], "laporan-kas-{$month}");
    }
}
