<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    public function test_timezone_is_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $this->assertSame('Asia/Jakarta', now()->timezoneName);
    }

    /**
     * Pengaman: test tidak boleh berjalan di database development/produksi.
     * (phpunit.xml memakai force="true" karena Docker menyetel DB_* sebagai env asli.)
     */
    public function test_tests_run_against_the_dedicated_test_database(): void
    {
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('guyub_test', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('session.driver'));
    }

    public function test_locale_is_indonesian(): void
    {
        $this->assertSame('id', config('app.locale'));
    }

    // SETUP-06 / BUG-03: variabel yang dibaca konfigurasi milik proyek ini (bukan bawaan framework)
    // dan variabel wajib produksi harus disebut di .env.example, walau hanya sebagai komentar.
    public function test_env_example_mentions_every_project_variable(): void
    {
        $example = file_get_contents(base_path('.env.example'));
        $variables = ['SESSION_SECURE_COOKIE', 'DB_DUMP_SKIP_SSL', 'AWS_ENDPOINT'];

        foreach (['guyub', 'backup'] as $config) {
            preg_match_all("/env\('([A-Z0-9_]+)'/", file_get_contents(config_path("{$config}.php")), $matches);
            $variables = [...$variables, ...$matches[1]];
        }

        foreach (array_unique($variables) as $variable) {
            $this->assertMatchesRegularExpression('/^#?\s*'.$variable.'=/m', $example, "{$variable} belum ada di .env.example.");
        }
    }
}
