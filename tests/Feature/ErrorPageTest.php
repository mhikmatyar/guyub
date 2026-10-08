<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\ErrorPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

// UI-06: pesan galat non-teknis, berbahasa Indonesia.
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.debug' => false]);
        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);

        // Rute bantu khusus test untuk memicu galat yang sulit dipicu dari luar.
        Route::middleware('web')->group(function (): void {
            Route::get('/_uji/rusak', fn () => throw new RuntimeException('SQLSTATE[HY000] rahasia internal'));
            Route::get('/_uji/kedaluwarsa', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
            Route::get('/_uji/sibuk', fn () => throw new TooManyRequestsHttpException);
            Route::get('/_uji/perbaikan', fn () => throw new ServiceUnavailableHttpException);
        });
    }

    private function assertFriendly(string $content): void
    {
        foreach (['Server Error', 'Not Found', 'Forbidden', 'Page Expired', 'Too Many Requests', 'Service Unavailable', 'SQLSTATE', 'rahasia internal', 'Exception', 'vendor/'] as $technical) {
            $this->assertStringNotContainsString($technical, $content, $technical);
        }
    }

    public function test_unknown_page_shows_a_plain_indonesian_message(): void
    {
        foreach (['/griya-demo/halaman-yang-tidak-ada', '/griya-demo/laporan/tidak-ada', '/perumahan-tidak-ada/login', '/tidak/ada/sama/sekali'] as $url) {
            $response = $this->get($url);

            $response->assertNotFound()->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('title', 'Halaman tidak ditemukan')
                ->where('message', ErrorPage::MESSAGES[404]['message']));
            $this->assertFriendly($response->getContent());
        }
    }

    public function test_message_written_by_the_app_is_shown_instead_of_the_general_one(): void
    {
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        $this->get('/griya-demo/laporan/kas/2025-01')->assertNotFound()->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('title', 'Halaman tidak ditemukan')
            ->where('message', 'Laporan bulan itu tidak tersedia.')
            ->where('tenant.name', 'Griya Demo'));
    }

    public function test_page_for_another_role_explains_it_without_technical_words(): void
    {
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        $response = $this->get('/griya-demo/admin/rumah');

        $response->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 403)
            ->where('title', 'Halaman ini bukan untuk akun Anda'));
        $this->assertFriendly($response->getContent());
    }

    public function test_application_fault_hides_technical_details(): void
    {
        $response = $this->get('/_uji/rusak');

        $response->assertStatus(500)->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 500)
            ->where('title', 'Ada gangguan di aplikasi')
            ->where('message', ErrorPage::MESSAGES[500]['message']));
        $this->assertFriendly($response->getContent());
    }

    public function test_expired_page_busy_and_maintenance_have_their_own_messages(): void
    {
        foreach (['/_uji/kedaluwarsa' => 419, '/_uji/sibuk' => 429, '/_uji/perbaikan' => 503] as $url => $status) {
            $response = $this->get($url);

            $response->assertStatus($status)->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', $status)
                ->where('title', ErrorPage::MESSAGES[$status]['title'])
                ->where('message', ErrorPage::MESSAGES[$status]['message']));
            $this->assertFriendly($response->getContent());
        }
    }

    public function test_requests_from_scripts_still_get_json(): void
    {
        $this->getJson('/griya-demo/halaman-yang-tidak-ada')->assertNotFound()->assertHeader('Content-Type', 'application/json');
        $this->getJson('/_uji/rusak')->assertStatus(500)->assertJsonPath('message', 'Server Error');
    }

    public function test_developers_still_see_the_real_error_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $response = $this->get('/_uji/rusak');
        $response->assertStatus(500);
        $this->assertStringContainsString('rahasia internal', $response->getContent());

        // Galat selain 500 tetap ramah walau mode debug.
        $this->get('/griya-demo/halaman-yang-tidak-ada')->assertInertia(fn (Assert $page) => $page->component('Error'));
    }
}
