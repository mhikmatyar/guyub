<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Jadwal harian (container `scheduler`: php artisan schedule:work)
|--------------------------------------------------------------------------
|
| Backup database + berkas nota tiap pukul 02.00 WIB (docs/DEPLOY.md §5). Arsip lama dibuang
| lebih dulu supaya ruang tersedia; pemeriksaan pagi memberi tahu bila backup semalam tidak ada.
|
*/

Schedule::command('backup:clean')->dailyAt('01:30')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('08:00')->timezone('Asia/Jakarta');
