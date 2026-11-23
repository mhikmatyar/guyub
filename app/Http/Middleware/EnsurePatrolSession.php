<?php

namespace App\Http\Middleware;

use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hanya meloloskan akun kelompok ronda yang loginnya masih berlaku
 * (belum lewat pagi dan PIN belum diganti). Alias: `patrol`.
 */
class EnsurePatrolSession
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $group = Auth::guard(PatrolAccess::GUARD)->user();

        if ($group === null) {
            // Sesi sudah hilang dari penyimpanan. Bila HP ini pernah masuk, beri tahu bahwa sesinya berakhir.
            $expired = $request->hasCookie(PatrolAccess::REMEMBER_COOKIE);

            return $this->toLogin($request, $expired ? 'Sesi ronda sudah berakhir. Silakan masuk lagi.' : null);
        }

        if (! PatrolAccess::isValid($request->session(), $group)) {
            PatrolAccess::end($request->session());

            return $this->toLogin($request, 'Sesi ronda sudah berakhir. Silakan masuk lagi.');
        }

        return $next($request);
    }

    private function toLogin(Request $request, ?string $message = null): Response
    {
        if ($request->expectsJson()) {
            abort(401, $message ?? 'Belum masuk.');
        }

        // Tautan stiker dibuka tanpa login: simpan tujuannya (hanya permintaan GET) supaya setelah login
        // langsung kembali ke sana, bukan ke beranda.
        if ($request->isMethod('GET')) {
            PatrolAccess::rememberIntended($request->session(), $request->getRequestUri());
        }

        $redirect = redirect(TenantUrl::route('login'));

        return $message === null ? $redirect : $redirect->with('status', $message);
    }
}
