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
}
