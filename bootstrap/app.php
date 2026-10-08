<?php

use App\Http\Middleware\EnsurePatrolSession;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use App\Support\ErrorPage;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
