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

        $request->session()->regenerate();
        PatrolAccess::start($request->session(), $group);

        return redirect(TenantUrl::route('patrol.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        PatrolAccess::end($request->session());

        // Sesi pengurus di browser yang sama (bila ada) tidak ikut dikeluarkan.
        $request->session()->regenerateToken();

        return redirect(TenantUrl::route('login'));
    }
}
