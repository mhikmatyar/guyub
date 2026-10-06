<?php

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
