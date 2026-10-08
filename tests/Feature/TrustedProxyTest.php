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

    public function test_forwarded_headers_from_the_internet_are_ignored(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(self::FORWARDED)
            ->get('/griya-demo/login');

        $response->assertOk();
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }
}
