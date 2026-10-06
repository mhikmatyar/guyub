<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'appName' => config('app.name'),
    ]);
});

// Halaman contoh komponen design system; tidak tersedia di produksi.
if (app()->environment(['local', 'testing'])) {
    Route::get('/_ui', fn () => Inertia::render('Dev/Components'));
}

/*
|--------------------------------------------------------------------------
| Route per perumahan: /{tenant}/...
|--------------------------------------------------------------------------
|
| Path memakai bahasa Indonesia (FLOWS.md); nama route bahasa Inggris.
| Middleware `tenant` menetapkan perumahan aktif dan membuang parameter
| {tenant}, jadi controller tidak menerimanya sebagai argumen.
|
*/

Route::prefix('{tenant}')
    ->where(['tenant' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->middleware('tenant')
    ->group(function (): void {
        Route::middleware('guest')->group(function (): void {
            Route::get('/login', [LoginController::class, 'create'])->name('login');
            Route::post('/login', [LoginController::class, 'store'])->name('login.store');
        });

        Route::middleware('auth')->group(function (): void {
            Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

            // Beranda sementara; halaman aslinya dibuat di T-33 (bendahara) dan T-15/T-42 (admin).
            Route::middleware('role:treasurer')->prefix('bendahara')->group(function (): void {
                Route::get('/', fn () => Inertia::render('Treasurer/Home'))->name('treasurer.home');
            });

            Route::middleware('role:admin')->prefix('admin')->group(function (): void {
                Route::get('/', fn () => Inertia::render('Admin/Home'))->name('admin.home');
            });
        });
    });
