<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Backup harian (docs/DEPLOY.md §5). Pembuatan dan pemulihan arsip sungguhan diperiksa manual
 * (OPS-01, OPS-02) karena butuh mysqldump dan server MySQL; di sini dijaga pengaturannya.
 */
class BackupConfigTest extends TestCase
{
    private function scheduled(string $command): ?Event
    {
        return collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, $command));
    }

    public function test_backup_runs_every_night_at_two_jakarta_time_after_cleaning_old_archives(): void
    {
        $clean = $this->scheduled('backup:clean');
        $run = $this->scheduled('backup:run');
        $monitor = $this->scheduled('backup:monitor');

        $this->assertNotNull($clean);
        $this->assertNotNull($run);
        $this->assertNotNull($monitor);

        $this->assertSame('30 1 * * *', $clean->expression);
        $this->assertSame('0 2 * * *', $run->expression);
        $this->assertSame('0 8 * * *', $monitor->expression);

        foreach ([$clean, $run, $monitor] as $event) {
            $this->assertSame('Asia/Jakarta', (string) $event->timezone);
        }
    }

    public function test_archive_contains_the_database_and_private_files_only(): void
    {
        $this->assertSame(['mysql'], config('backup.backup.source.databases'));
        // Foto nota dan logo perumahan tersimpan di disk "local" = storage/app/private.
        $this->assertSame([Storage::disk('local')->path('')], array_map(fn (string $path) => rtrim($path, '/\\').DIRECTORY_SEPARATOR, config('backup.backup.source.files.include')));
    }

    public function test_archives_are_not_stored_inside_the_folder_being_backed_up(): void
    {
        $this->assertSame(['backups'], config('backup.backup.destination.disks'));
        $this->assertSame(config('backup.backup.destination.disks'), config('backup.monitor_backups.0.disks'));

        $destination = Storage::disk('backups')->path('');

        foreach (config('backup.backup.source.files.include') as $included) {
            $this->assertStringStartsNotWith(rtrim($included, '/\\').DIRECTORY_SEPARATOR, $destination);
        }

        // Arsip tidak boleh bisa diunduh lewat alamat web.
        $this->assertFalse(config('filesystems.disks.backups.serve'));
    }

    public function test_daily_archives_are_kept_for_thirty_days(): void
    {
        $this->assertSame(30, config('backup.cleanup.default_strategy.keep_daily_backups_for_days'));
    }

    public function test_nobody_is_notified_unless_an_address_is_configured(): void
    {
        foreach (config('backup.notifications.notifications') as $channels) {
            $this->assertSame([], $channels);
        }
    }
}
