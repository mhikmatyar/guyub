<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengunjung yang membuka alamat publik dengan http:// dialihkan ke https:// (OPS-05).
 *
 * Hanya berlaku bila situs memang khusus HTTPS (cookie sesi `Secure`, SESSION_SECURE_COOKIE=true) dan
 * permintaannya datang lewat proxy tepercaya (cloudflared) yang menyatakan protokol aslinya http.
 * Permintaan langsung ke container tanpa header proxy (healthcheck Docker ke /up, dev lokal) tidak
 * dialihkan. Tujuan selalu port 443 bawaan: alamat publik tidak pernah memakai port lain.
 */
class RedirectToHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            config('session.secure') === true
            && $request->isFromTrustedProxy()
            && $request->headers->has('X-Forwarded-Proto')
            && ! $request->isSecure()
        ) {
            $target = 'https://'.$request->getHost().$request->getRequestUri();

            // 308 untuk kiriman data supaya metode dan isinya tidak berubah menjadi GET.
            $status = $request->isMethodSafe() ? 301 : 308;

            return redirect()->to($target, $status);
        }

        return $next($request);
    }
}
