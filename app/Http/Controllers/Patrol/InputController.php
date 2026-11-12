<?php

namespace App\Http\Controllers\Patrol;

use App\Http\Controllers\Controller;
use App\Services\PatrolScreenData;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Layar input jimpitan (F-04): kotak rumah per blok untuk sesi malam ini.
 */
class InputController extends Controller
{
    public function __invoke(PatrolScreenData $screen, TenantContext $context): Response|RedirectResponse
    {
        $session = $screen->tonightSessionOf(Auth::guard(PatrolAccess::GUARD)->user());

        // Belum absen (atau malam ini bukan milik kelompok ini): mulai dari daftar hadir.
        if ($session === null) {
            return redirect(TenantUrl::route('patrol.attendance'));
        }

        return Inertia::render('Patrol/Input', [
            ...$screen->props($session),
            // Stiker QR memuat id perumahan (HouseQr): scanner menolak stiker perumahan lain (T-69).
            'qrTenant' => $context->require()->getKey(),
        ]);
    }
}
