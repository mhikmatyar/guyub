<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar di semua respons web:
 * - nosniff: browser tidak menebak jenis berkas (foto nota/logo tidak bisa dijalankan sebagai skrip);
 * - SAMEORIGIN: halaman Guyub tidak bisa dibingkai situs lain (mencegah klik jebakan);
 * - Referrer-Policy: alamat lengkap (yang memuat slug perumahan) tidak ikut ke situs lain;
 * - HSTS: hanya lewat HTTPS, dan hanya dikirim saat permintaannya memang HTTPS.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), payment=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
