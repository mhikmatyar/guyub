<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StaffLoginRequest;
use App\Models\PatrolGroup;
use App\Services\PatrolSessionService;
use App\Support\PatrolAccess;
use App\Support\StaffAccess;
use App\Support\Tenancy\TenantUrl;
use App\Support\Weekday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(PatrolSessionService $sessions): Response
    {
        return Inertia::render('Auth/Login', [
            // Kelompok pemegang sesi malam ini (mis. sesi pengganti saat tukar jadwal), supaya langsung terpilih.
            'tonightGroupId' => $sessions->sessionOn($sessions->nightDate())?->patrol_group_id,
            // Hanya kelompok periode jadwal yang aktif di perumahan ini.
            'groups' => PatrolAccess::loginableGroups()
                ->get()
                ->map(fn (PatrolGroup $group) => [
                    'id' => $group->id,
                    'name' => $group->display_name,
                    'weekday' => Weekday::label($group->weekday),
                ]),
        ]);
    }

    public function store(StaffLoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        StaffAccess::remember($request->session(), $user);

        return redirect()->intended(TenantUrl::homeFor($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        // Sesi tidak dikosongkan seluruhnya: login akun kelompok di HP yang sama tetap berlaku.
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect(TenantUrl::route('login'));
    }
}
