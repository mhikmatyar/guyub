<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Di produksi aplikasi berada di belakang Cloudflare Tunnel (cloudflared → http://app:8000).
 * BUG-04: tanpa proxy tepercaya, aplikasi mengira semua permintaan HTTP biasa (OPS-05).
 */
class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    private const FORWARDED = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'guyub.example.com', 'X-Forwarded-Port' => '443'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Tenant::factory()->create(['slug' => 'griya-demo']);
    }

    public function test_requests_forwarded_by_the_tunnel_are_treated_as_https(): void
    {
        // Alamat pengirim = container cloudflared di jaringan Docker.
        $response = $this->withServerVariables(['REMOTE_ADDR' => '172.19.0.6'])
            ->withHeaders(self::FORWARDED)
            ->get('/griya-demo/login');

        $response->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        // Tamu dialihkan ke alamat publik yang https, bukan http://app:8000.
        $this->withServerVariables(['REMOTE_ADDR' => '172.19.0.6'])
            ->withHeaders(self::FORWARDED)
            ->get('/griya-demo/bendahara')
            ->assertRedirect('https://guyub.example.com/griya-demo/login');
    }

    public function test_plain_http_through_the_tunnel_is_redirected_to_https(): void
    {
        config(['session.secure' => true]);
        $http = ['X-Forwarded-Proto' => 'http', 'X-Forwarded-Host' => 'guyub.example.com'];

        $this->withServerVariables(['REMOTE_ADDR' => '172.19.0.6'])
            ->withHeaders($http)
            ->get('/griya-demo/info?bulan=2026-10')
            ->assertStatus(301)
            ->assertRedirect('https://guyub.example.com/griya-demo/info?bulan=2026-10');

        // Kiriman data memakai 308 supaya metode dan isinya tidak hilang.
        $this->withServerVariables(['REMOTE_ADDR' => '172.19.0.6'])
            ->withHeaders($http)
            ->post('/griya-demo/login', ['phone' => '0812'])
            ->assertStatus(308)
            ->assertRedirect('https://guyub.example.com/griya-demo/login');

        // HTTPS lewat tunnel tetap dilayani biasa.
        $this->withServerVariables(['REMOTE_ADDR' => '172.19.0.6'])
            ->withHeaders(self::FORWARDED)
            ->get('/griya-demo/login')
            ->assertOk();
    }

    public function test_requests_without_proxy_headers_are_not_redirected(): void
    {
        config(['session.secure' => true]);

        // Healthcheck Docker langsung ke container: tanpa header proxy.
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/up')->assertOk();

        // Header proxy dari alamat internet tidak dipercaya, jadi tidak memicu pengalihan.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(['X-Forwarded-Proto' => 'http'])
            ->get('/griya-demo/login')
            ->assertOk();
    }

    public function test_http_is_not_redirected_when_the_site_is_not_https_only(): void
    {
        config(['session.secure' => false]);

        $this->withServerVariables(['REMOTE_ADDR' => '172.19.0.6'])
            ->withHeaders(['X-Forwarded-Proto' => 'http', 'X-Forwarded-Host' => 'guyub.example.com'])
            ->get('/griya-demo/login')
            ->assertOk();
    }

    public function test_forwarded_headers_from_the_internet_are_ignored(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(self::FORWARDED)
            ->get('/griya-demo/login');

        $response->assertOk();
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }
}
