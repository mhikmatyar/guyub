<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo']);
    }

    // F13-12
    public function test_each_housing_estate_has_an_installable_manifest(): void
    {
        $response = $this->get('/griya-demo/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('name', 'Guyub Griya Demo')
            ->assertJsonPath('short_name', 'Guyub')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('start_url', '/griya-demo/ronda')
            ->assertJsonPath('scope', '/griya-demo/')
            ->assertJsonPath('theme_color', '#1F5C3F')
            ->assertJsonCount(3, 'icons');

        // Syarat pasang di Android: ikon PNG 192 dan 512 yang benar-benar ada, plus satu yang maskable.
        $icons = collect($response->json('icons'));

        $this->assertEqualsCanonicalizing(['192x192', '512x512', '512x512'], $icons->pluck('sizes')->all());
        $this->assertContains('maskable', $icons->pluck('purpose')->all());

        foreach ($icons as $icon) {
            $path = public_path(ltrim($icon['src'], '/'));

            $this->assertFileExists($path);
            [$width, $height] = getimagesize($path);
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
    }

    public function test_manifest_is_public_and_unknown_housing_estates_have_none(): void
    {
        $this->assertGuest();
        $this->get('/griya-demo/manifest.webmanifest')->assertOk();
        $this->get('/tidak-ada/manifest.webmanifest')->assertNotFound();
    }

    // F13-12
    public function test_pages_link_the_manifest_of_their_own_housing_estate(): void
    {
        $this->get('/griya-demo/login')
            ->assertOk()
            ->assertSee('<link rel="manifest" href="/griya-demo/manifest.webmanifest">', false)
            ->assertSee('<meta name="theme-color" content="#1F5C3F">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', false);

        // Halaman tanpa perumahan tidak punya manifest.
        $this->get('/')->assertOk()->assertDontSee('rel="manifest"', false);
    }

    // F13-11
    public function test_service_worker_is_served_from_the_site_root_and_only_handles_patrol_pages(): void
    {
        $path = public_path('sw.js');

        $this->assertFileExists($path);
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));

        $source = file_get_contents($path);

        // Pola halaman yang disimpan untuk dipakai tanpa sinyal.
        $this->assertSame(1, preg_match('#const PATROL_PAGE = /(.+)/;#', $source, $match));
        $pattern = '/'.$match[1].'/';

        foreach (['/griya-demo/ronda', '/griya-demo/ronda/', '/griya-demo/ronda/hadir', '/griya-demo/ronda/input', '/griya-demo/ronda/serah', '/griya-demo/ronda/selesai'] as $url) {
            $this->assertSame(1, preg_match($pattern, $url), $url);
        }

        // Halaman pengurus, login, dan kiriman data tidak pernah disimpan.
        foreach (['/griya-demo/login', '/griya-demo/admin', '/griya-demo/bendahara', '/griya-demo/ronda/sesi/1/sync', '/griya-demo/ronda/sesi/1/serah', '/griya-demo/ronda/keluar', '/'] as $url) {
            $this->assertSame(0, preg_match($pattern, $url), $url);
        }
    }
}
