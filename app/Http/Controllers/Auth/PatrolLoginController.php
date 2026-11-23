<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PatrolLoginRequest;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PatrolLoginController extends Controller
{
    public function store(PatrolLoginRequest $request): RedirectResponse
    {
        $group = $request->authenticate();
        $home = TenantUrl::route('patrol.home');

        // Diambil sebelum sesi diperbarui; hanya tujuan di dalam ronda perumahan ini.
        $intended = PatrolAccess::pullIntended($request->session(), $home);

        $request->session()->regenerate();
        PatrolAccess::start($request->session(), $group);

        return redirect($intended ?? $home);
    }

    public function destroy(Request $request): RedirectResponse
    {
        PatrolAccess::end($request->session());
        PatrolAccess::forgetRemembered();

        // Sesi pengurus di browser yang sama (bila ada) tidak ikut dikeluarkan.
        $request->session()->regenerateToken();

        return redirect(TenantUrl::route('login'));
    }
}
