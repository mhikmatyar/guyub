<?php

use App\Http\Controllers\Admin\DuesRateController;
use App\Http\Controllers\Admin\ExpenseCategoryController;
use App\Http\Controllers\Admin\HouseController;
use App\Http\Controllers\Admin\HouseImportController;
use App\Http\Controllers\Admin\HouseStickerController;
use App\Http\Controllers\Admin\OccupancyController;
use App\Http\Controllers\Admin\OpeningBalanceController;
use App\Http\Controllers\Admin\PatrolGroupController;
use App\Http\Controllers\Admin\PatrolMemberController;
use App\Http\Controllers\Admin\PatrolPeriodController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PatrolLoginController;
use App\Http\Controllers\Patrol\AttendanceController;
use App\Http\Controllers\Patrol\HandoverController;
use App\Http\Controllers\Patrol\HistoryController;
use App\Http\Controllers\Patrol\InputController;
use App\Http\Controllers\Patrol\SyncController;
use App\Http\Controllers\Public\HouseInfoController;
use App\Http\Controllers\Public\InfoController;
use App\Http\Controllers\Public\TenantLogoController;
use App\Http\Controllers\Public\WebManifestController;
use App\Http\Controllers\Report\CashReportController;
use App\Http\Controllers\Report\FundUsageReportController;
use App\Http\Controllers\Report\GroupReportController;
use App\Http\Controllers\Report\ReportExcelController;
use App\Http\Controllers\Report\ReportPdfController;
use App\Http\Controllers\Report\ResidentReportController;
use App\Http\Controllers\Report\YearlyReportController;
use App\Http\Controllers\Staff\PatrolNightController;
use App\Http\Controllers\Staff\ThemeController;
use App\Http\Controllers\Treasurer\CashController;
use App\Http\Controllers\Treasurer\CorrectionController;
use App\Http\Controllers\Treasurer\DepositController;
use App\Http\Controllers\Treasurer\DirectDepositController;
use App\Http\Controllers\Treasurer\LoanController;
use App\Http\Controllers\Treasurer\ResidentController;
use App\Services\BookClosingService;
use App\Services\DashboardService;
use App\Services\PatrolGroupRecapService;
use App\Services\PatrolNightOverview;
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
        // Satu halaman login untuk dua jenis akun: pengurus (guard web) dan kelompok ronda (guard patrol).
        Route::middleware('guest')->group(function (): void {
            Route::get('/login', [LoginController::class, 'create'])->name('login');
            Route::post('/login', [LoginController::class, 'store'])->name('login.store');
        });
        Route::post('/login/kelompok', [PatrolLoginController::class, 'store'])->name('patrol.login');

        // Logo perumahan (publik: dipakai di halaman login, halaman warga, dan laporan).
        Route::get('/logo', TenantLogoController::class)->name('tenant.logo');

        // Info kas untuk warga (F-12): tanpa login, opsional kode akses. Hanya total kas.
        Route::get('/info', [InfoController::class, 'show'])->name('public.info');
        Route::post('/info/kode', [InfoController::class, 'unlock'])->name('public.info.unlock');
        // Cek rumah dengan PIN rumah (F-12): hanya satu rumah, setelah PIN benar.
        Route::get('/info/rumah', [HouseInfoController::class, 'show'])->name('public.info.house');
        Route::post('/info/rumah', [HouseInfoController::class, 'unlock'])->name('public.info.house.unlock');
        Route::get('/info/{month}', [InfoController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('public.info.month');
        Route::get('/info/{month}/pdf', [InfoController::class, 'pdf'])->where('month', '\d{4}-\d{2}')->name('public.info.pdf');

        // Manifest PWA perumahan ini (ikon dan layar penuh saat ditambahkan ke layar utama HP).
        Route::get('/manifest.webmanifest', WebManifestController::class)->name('tenant.manifest');

        Route::middleware('patrol')->prefix('ronda')->group(function (): void {
            // Beranda petugas, absensi, input jimpitan, dan serah terima.
            Route::get('/', [AttendanceController::class, 'home'])->name('patrol.home');
            Route::get('/hadir', [AttendanceController::class, 'create'])->name('patrol.attendance');
            Route::post('/hadir', [AttendanceController::class, 'store'])->name('patrol.attendance.store');
            Route::get('/input', InputController::class)->name('patrol.input');
            Route::get('/riwayat', [HistoryController::class, 'index'])->name('patrol.history');
            Route::get('/riwayat/{session}', [HistoryController::class, 'show'])->whereNumber('session')->name('patrol.history.show');
            Route::get('/serah', [HandoverController::class, 'show'])->name('patrol.handover');
            Route::get('/selesai', [HandoverController::class, 'done'])->name('patrol.done');
            Route::post('/sesi/{session}/serah', [HandoverController::class, 'store'])->whereNumber('session')->name('patrol.sessions.submit');
            Route::post('/sesi/{session}/sync', SyncController::class)->whereNumber('session')->name('patrol.sessions.sync');
            Route::post('/keluar', [PatrolLoginController::class, 'destroy'])->name('patrol.logout');
        });

        Route::middleware(['auth', 'staff'])->group(function (): void {
            Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

            // Pilihan mode gelap/terang pengurus, disimpan di akunnya (F-21).
            Route::post('/tema', ThemeController::class)->name('theme.update');

            // Malam ronda: sesi pengganti (tukar jadwal) dan catatan "tidak ada sesi". Bendahara atau admin.
            Route::middleware('role:treasurer,admin')->prefix('malam')->group(function (): void {
                Route::post('/pengganti', [PatrolNightController::class, 'storeSubstitute'])->name('nights.substitute');
                Route::post('/tidak-ada-sesi', [PatrolNightController::class, 'storeNoSession'])->name('nights.no-session');
            });

            // Laporan (F-09): bendahara dan admin.
            Route::middleware('role:treasurer,admin')->prefix('laporan')->group(function (): void {
                Route::get('/kas', [CashReportController::class, 'index'])->name('reports.cash.index');
                Route::get('/kas/{month}', [CashReportController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('reports.cash');
                Route::get('/penghuni/{month}', [ResidentReportController::class, 'index'])->where('month', '\d{4}-\d{2}')->name('reports.residents');
                Route::get('/penghuni/{month}/rumah/{house}', [ResidentReportController::class, 'show'])->where('month', '\d{4}-\d{2}')->whereNumber('house')->name('reports.residents.show');
                Route::get('/harian/{month}', [ResidentReportController::class, 'daily'])->where('month', '\d{4}-\d{2}')->name('reports.daily');
                Route::get('/tahunan/{year}', YearlyReportController::class)->where('year', '\d{4}')->name('reports.yearly');
                Route::get('/penggunaan-dana', FundUsageReportController::class)->name('reports.fund-usage');
                Route::get('/kelompok', GroupReportController::class)->name('reports.groups');

                // Ekspor PDF (angka dari ReportService yang sama dengan halaman layar).
                Route::get('/kas/{month}/pdf', [ReportPdfController::class, 'cash'])->where('month', '\d{4}-\d{2}')->name('reports.cash.pdf');
                Route::get('/penghuni/{month}/pdf', [ReportPdfController::class, 'residents'])->where('month', '\d{4}-\d{2}')->name('reports.residents.pdf');
                Route::get('/tahunan/{year}/pdf', [ReportPdfController::class, 'yearly'])->where('year', '\d{4}')->name('reports.yearly.pdf');

                // Ekspor Excel: sel angka sungguhan, sumber data sama.
                Route::get('/kas/{month}/excel', [ReportExcelController::class, 'cash'])->where('month', '\d{4}-\d{2}')->name('reports.cash.excel');
                Route::get('/penghuni/{month}/excel', [ReportExcelController::class, 'residents'])->where('month', '\d{4}-\d{2}')->name('reports.residents.excel');
                Route::get('/tahunan/{year}/excel', [ReportExcelController::class, 'yearly'])->where('year', '\d{4}')->name('reports.yearly.excel');
            });

            Route::middleware('role:treasurer')->prefix('bendahara')->group(function (): void {
                Route::get('/', fn (DashboardService $dashboard) => Inertia::render('Treasurer/Home', ['overview' => $dashboard->overview()]))->name('treasurer.home');

                Route::get('/setoran', [DepositController::class, 'index'])->name('treasurer.deposits.index');
                Route::get('/setoran/langsung', [DirectDepositController::class, 'create'])->name('treasurer.direct-deposits.create');
                Route::post('/setoran/langsung', [DirectDepositController::class, 'store'])->name('treasurer.direct-deposits.store');
                Route::get('/setoran/{session}', [DepositController::class, 'show'])->whereNumber('session')->name('treasurer.deposits.show');
                Route::post('/setoran/{session}/konfirmasi', [DepositController::class, 'confirm'])->whereNumber('session')->name('treasurer.deposits.confirm');
                Route::post('/setoran/{session}/serah', [DepositController::class, 'submitOnBehalf'])->whereNumber('session')->name('treasurer.deposits.submit-on-behalf');

                Route::get('/kas', [CashController::class, 'index'])->name('treasurer.cash');
                Route::post('/kas/tutup-buku', [CashController::class, 'close'])->name('treasurer.cash.close');
                Route::get('/kas/pengeluaran', [CashController::class, 'createExpense'])->name('treasurer.expenses.create');
                Route::post('/kas/pengeluaran', [CashController::class, 'storeExpense'])->name('treasurer.expenses.store');
                Route::get('/kas/{transaction}/nota', [CashController::class, 'receipt'])->whereNumber('transaction')->name('treasurer.cash.receipt');

                Route::get('/kas/pinjaman', [LoanController::class, 'index'])->name('treasurer.loans.index');
                Route::get('/kas/pinjaman/baru', [LoanController::class, 'create'])->name('treasurer.loans.create');
                Route::post('/kas/pinjaman', [LoanController::class, 'store'])->name('treasurer.loans.store');
                Route::post('/kas/pinjaman/{loan}/cicilan', [LoanController::class, 'repay'])->whereNumber('loan')->name('treasurer.loans.repay');

                // Koreksi nominal yang sudah terkunci: alasan wajib, tercatat di audit_logs (F-10).
                Route::post('/koreksi/setoran/{contribution}', [CorrectionController::class, 'contribution'])->whereNumber('contribution')->name('treasurer.corrections.contribution');
                Route::post('/koreksi/pengeluaran/{transaction}', [CorrectionController::class, 'expense'])->whereNumber('transaction')->name('treasurer.corrections.expense');
                Route::post('/koreksi/sesi/{session}', [CorrectionController::class, 'received'])->whereNumber('session')->name('treasurer.corrections.received');

                Route::get('/warga', [ResidentController::class, 'index'])->name('treasurer.residents');
                Route::get('/warga/{house}', [ResidentController::class, 'show'])->whereNumber('house')->name('treasurer.residents.show');
            });

            Route::middleware('role:admin')->prefix('admin')->group(function (): void {
                // Ringkasan sementara; dashboard admin dibuat di T-42.
                Route::get('/', fn (PatrolNightOverview $nights, DashboardService $dashboard, BookClosingService $closings, PatrolGroupRecapService $groupRecap) => Inertia::render('Admin/Home', [
                    // Angka yang sama dengan beranda bendahara (satu service).
                    'overview' => $dashboard->overview(),
                    'details' => $dashboard->monthDetails(),
                    'bars' => $dashboard->nightlyIncome(),
                    'closingDue' => $closings->nextMonthToClose(),
                    'nights' => $nights->props(),
                    'groupRecap' => ($period = $groupRecap->defaultPeriod()) === null ? null : $groupRecap->recap($period),
                ]))->name('admin.home');

                Route::get('/pengaturan', [SettingsController::class, 'edit'])->name('admin.settings');
                Route::post('/pengaturan/perumahan', [SettingsController::class, 'updateProfile'])->name('admin.settings.profile');
                Route::post('/pengaturan/alamat', [SettingsController::class, 'updateSlug'])->name('admin.settings.slug');
                Route::post('/pengaturan/nominal', [SettingsController::class, 'updateQuickAmounts'])->name('admin.settings.quick-amounts');
                Route::post('/pengaturan/kode-rumah', [SettingsController::class, 'updateHouseCodeFormat'])->name('admin.settings.house-code');
                Route::post('/pengaturan/tarif', [DuesRateController::class, 'store'])->name('admin.settings.rates.store');
                Route::post('/pengaturan/pesan-wa', [SettingsController::class, 'updateWhatsAppTemplate'])->name('admin.settings.whatsapp');
                Route::post('/pengaturan/info-warga', [SettingsController::class, 'updatePublicInfo'])->name('admin.settings.public-info');

                Route::get('/rumah', [HouseController::class, 'index'])->name('admin.houses.index');
                Route::post('/rumah', [HouseController::class, 'store'])->name('admin.houses.store');
                Route::get('/rumah/stiker-qr', HouseStickerController::class)->name('admin.houses.stickers');
                Route::get('/rumah/import', [HouseImportController::class, 'create'])->name('admin.houses.import');
                Route::get('/rumah/import/contoh', [HouseImportController::class, 'template'])->name('admin.houses.import.template');
                Route::post('/rumah/import/periksa', [HouseImportController::class, 'preview'])->name('admin.houses.import.preview');
                Route::post('/rumah/import', [HouseImportController::class, 'store'])->name('admin.houses.import.store');
                Route::get('/rumah/{house}', [HouseController::class, 'show'])->whereNumber('house')->name('admin.houses.show');
                Route::post('/rumah/{house}/pin', [HouseController::class, 'issuePin'])->whereNumber('house')->name('admin.houses.pin');
                Route::post('/rumah/{house}/penghuni', [OccupancyController::class, 'store'])->whereNumber('house')->name('admin.occupancies.store');
                Route::post('/rumah/{house}/ganti-penghuni', [OccupancyController::class, 'replace'])->whereNumber('house')->name('admin.occupancies.replace');
                Route::put('/penghuni/{occupancy}', [OccupancyController::class, 'update'])->whereNumber('occupancy')->name('admin.occupancies.update');
                Route::put('/rumah/{house}', [HouseController::class, 'update'])->whereNumber('house')->name('admin.houses.update');
                Route::delete('/rumah/{house}', [HouseController::class, 'destroy'])->whereNumber('house')->name('admin.houses.destroy');

                Route::get('/saldo-awal', [OpeningBalanceController::class, 'edit'])->name('admin.opening-balance');
                Route::put('/saldo-awal/tanggal', [OpeningBalanceController::class, 'updateGoLive'])->name('admin.opening-balance.go-live');
                Route::put('/saldo-awal/kas', [OpeningBalanceController::class, 'updateCash'])->name('admin.opening-balance.cash');
                Route::put('/saldo-awal/penghuni/{occupancy}', [OpeningBalanceController::class, 'updateOccupancy'])->whereNumber('occupancy')->name('admin.opening-balance.occupancy');
                Route::post('/saldo-awal/pinjaman', [OpeningBalanceController::class, 'storeLoan'])->name('admin.opening-balance.loans.store');

                Route::get('/kategori', [ExpenseCategoryController::class, 'index'])->name('admin.expense-categories.index');
                Route::post('/kategori', [ExpenseCategoryController::class, 'store'])->name('admin.expense-categories.store');
                Route::put('/kategori/urutan', [ExpenseCategoryController::class, 'reorder'])->name('admin.expense-categories.reorder');
                Route::put('/kategori/{category}', [ExpenseCategoryController::class, 'update'])->whereNumber('category')->name('admin.expense-categories.update');
                Route::post('/catatan-kebijakan', [ExpenseCategoryController::class, 'storePolicyNote'])->name('admin.policy-notes.store');

                Route::get('/pengguna', [StaffController::class, 'index'])->name('admin.staff.index');
                Route::post('/pengguna', [StaffController::class, 'store'])->name('admin.staff.store');
                Route::put('/pengguna/{user}', [StaffController::class, 'update'])->whereNumber('user')->name('admin.staff.update');
                Route::put('/pengguna/{user}/pin', [StaffController::class, 'resetPin'])->whereNumber('user')->name('admin.staff.pin');
                Route::put('/pengguna/{user}/status', [StaffController::class, 'updateStatus'])->whereNumber('user')->name('admin.staff.status');

                Route::get('/kelompok', [PatrolGroupController::class, 'index'])->name('admin.patrol-groups.index');
                Route::post('/periode-ronda', [PatrolPeriodController::class, 'store'])->name('admin.patrol-periods.store');
                Route::put('/periode-ronda/{period}', [PatrolPeriodController::class, 'update'])->whereNumber('period')->name('admin.patrol-periods.update');
                Route::post('/periode-ronda/{period}/kelompok', [PatrolGroupController::class, 'store'])->whereNumber('period')->name('admin.patrol-groups.store');
                Route::get('/kelompok/{group}', [PatrolGroupController::class, 'show'])->whereNumber('group')->name('admin.patrol-groups.show');
                Route::post('/kelompok/{group}/anggota', [PatrolMemberController::class, 'store'])->whereNumber('group')->name('admin.patrol-members.store');
                Route::put('/anggota-ronda/{member}', [PatrolMemberController::class, 'update'])->whereNumber('member')->name('admin.patrol-members.update');
                Route::delete('/anggota-ronda/{member}', [PatrolMemberController::class, 'destroy'])->whereNumber('member')->name('admin.patrol-members.destroy');
                Route::put('/kelompok/{group}', [PatrolGroupController::class, 'update'])->whereNumber('group')->name('admin.patrol-groups.update');
                Route::put('/kelompok/{group}/pin', [PatrolGroupController::class, 'updatePin'])->whereNumber('group')->name('admin.patrol-groups.pin');
                Route::delete('/kelompok/{group}', [PatrolGroupController::class, 'destroy'])->whereNumber('group')->name('admin.patrol-groups.destroy');
            });
        });
    });
