<?php

namespace App\Http\Middleware;

use App\Support\StaffAccess;
use App\Support\Tenancy\TenantUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengeluarkan pengurus yang akunnya dinonaktifkan atau PIN-nya diganti sejak ia login.
 * Dipasang setelah middleware `auth`. Alias: `staff`.
 */
class EnsureStaffIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user(StaffAccess::GUARD);

        if ($user !== null && ! StaffAccess::isValid($request->session(), $user)) {
            StaffAccess::end($request->session());

            if ($request->expectsJson()) {
                abort(401, 'Sesi sudah berakhir.');
            }

            return redirect(TenantUrl::route('login'))->with('status', 'Sesi Anda sudah berakhir. Silakan masuk lagi.');
        }

        return $next($request);
    }
}
