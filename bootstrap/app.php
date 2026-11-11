<?php

use App\Http\Middleware\EnsurePatrolSession;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RedirectToHttps;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ErrorPage;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        // Produksi: permintaan datang lewat cloudflared di jaringan Docker internal dan membawa
        // X-Forwarded-Proto: https. Tanpa ini aplikasi mengira permintaannya HTTP biasa: tautan dan
        // pengalihan menjadi http:// dan HSTS tidak dikirim. Yang dipercaya hanya alamat jaringan
        // privat (container lain dan mesin itu sendiri), bukan alamat dari internet.
        $middleware->trustProxies(at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.1']);

        // http:// lewat tunnel dialihkan ke https:// sebelum apa pun diproses (OPS-05).
        $middleware->prepend(RedirectToHttps::class);

        // Global (bukan hanya grup web): halaman galat untuk alamat yang tidak dikenal pun membawa header keamanan.
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'role' => EnsureRole::class,
            'patrol' => EnsurePatrolSession::class,
            'staff' => EnsureStaffIsActive::class,
        ]);

        // Tamu diarahkan ke halaman login perumahannya; yang sudah login ke berandanya.
        $middleware->redirectGuestsTo(
            fn () => app(TenantContext::class)->has() ? TenantUrl::route('login') : '/',
        );
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->user() !== null && app(TenantContext::class)->has()
                ? TenantUrl::homeFor($request->user())
                : '/',
        );

        // Tenant harus sudah aktif sebelum pengguna dimuat dari sesi (users ter-scope tenant).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ResolveTenant::class,
        );

        // Akun kelompok diperiksa sebelum ID di alamat dicari: tamu selalu diarahkan ke login,
        // tidak bisa menebak ID mana yang ada dari beda jawaban 404 dan 302.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsurePatrolSession::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // PIN tidak pernah disimpan ke sesi sebagai "input lama" saat validasi gagal.
        $exceptions->dontFlash(['pin', 'group_pin']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Halaman galat berbahasa Indonesia tanpa istilah teknis (403, 404, 419, 429, 500, 503).
        $exceptions->respond(ErrorPage::respond(...));
    })->create();
