<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
|--------------------------------------------------------------------------
| Backup harian (spatie/laravel-backup) — docs/DEPLOY.md §5
|--------------------------------------------------------------------------
|
| Isi arsip: dump database MySQL + folder berkas pribadi (foto nota dan logo perumahan).
| Tujuan diatur lewat BACKUP_DISKS (dipisah koma). "backups" = folder storage/app/backups di
| server itu sendiri; "s3" = penyimpanan S3-compatible di luar server (mis. Cloudflare R2).
| Untuk homeserver, tujuan di luar server wajib ada: backup di disk yang sama ikut hilang
| bila laptopnya rusak.
|
*/

$disks = array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DISKS', 'backups')))));

// Pemberitahuan hanya untuk kegagalan, dan hanya bila alamat email tujuan diisi.
$alert = env('BACKUP_NOTIFY_EMAIL') ? ['mail'] : [];

return [

    'backup' => [
        // Nama folder arsip di disk tujuan.
        'name' => env('BACKUP_NAME', 'guyub'),

        'source' => [
            'files' => [
                // Hanya berkas yang tidak bisa dibuat ulang dari kode: foto nota dan logo.
                'include' => [
                    storage_path('app/private'),
                ],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                // Di dalam arsip berkas tampil sebagai "private/tenants/...".
                'relative_path' => storage_path('app'),
            ],

            'databases' => [
                'mysql',
            ],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',
            'disks' => $disks,
            // Bila ada dua tujuan dan salah satunya gagal, tujuan lain tetap diisi.
            'continue_on_failure' => true,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // Bila diisi, arsip dienkripsi (AES-256). Tanpa kata sandi ini arsip tidak bisa dibuka lagi.
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        'encryption' => 'default',

        'verify_backup' => false,
        'tries' => 1,
        'retry_delay' => 0,
    ],

    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class => $alert,
            UnhealthyBackupWasFoundNotification::class => $alert,
            CleanupHasFailedNotification::class => $alert,
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            // Paket ini menolak alamat kosong; alamat pengganti tidak pernah dikirimi apa pun
            // karena tanpa BACKUP_NOTIFY_EMAIL tidak ada kanal pemberitahuan yang aktif.
            'to' => env('BACKUP_NOTIFY_EMAIL') ?: 'backup@example.com',
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'Guyub'),
            ],
        ],

        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
        'webhook' => ['url' => ''],
    ],

    'log_channel' => null,

    // `backup:monitor`: backup dianggap tidak sehat bila arsip terbaru lebih tua dari 2 hari.
    'monitor_backups' => [
        [
            'name' => env('BACKUP_NAME', 'guyub'),
            'disks' => $disks,
            'health_checks' => [
                MaximumAgeInDays::class => 2,
                MaximumStorageInMegabytes::class => 5000,
            ],
        ],
    ],

    // `backup:clean`: semua arsip 7 hari terakhir, lalu satu per hari sampai 30 hari (DEPLOY §5),
    // sesudah itu makin jarang.
    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 30,
            'keep_weekly_backups_for_weeks' => 8,
            'keep_monthly_backups_for_months' => 4,
            'keep_yearly_backups_for_years' => 2,
            'delete_oldest_backups_when_using_more_megabytes_than' => 5000,
        ],

        'tries' => 1,
        'retry_delay' => 0,
    ],

];
