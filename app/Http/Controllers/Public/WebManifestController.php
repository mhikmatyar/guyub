<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\JsonResponse;

/**
 * Manifest PWA per perumahan (F-13): supaya "Tambahkan ke Layar Utama" membuka
 * Guyub perumahan itu dalam layar penuh dengan ikon Guyub.
 */
class WebManifestController extends Controller
{
    public function __invoke(TenantContext $context): JsonResponse
    {
        $tenant = $context->require();

        return response()
            ->json([
                'name' => 'Guyub '.$tenant->name,
                'short_name' => 'Guyub',
                'description' => 'Iuran warga, rapi & terbuka',
                'lang' => 'id',
                'id' => '/'.$tenant->slug.'/',
                // Petugas langsung ke beranda ronda; yang belum masuk dialihkan ke halaman login.
                'start_url' => parse_url(TenantUrl::route('patrol.home'), PHP_URL_PATH),
                'scope' => '/'.$tenant->slug.'/',
                'display' => 'standalone',
                'orientation' => 'portrait',
                'background_color' => '#F6F4EE',
                'theme_color' => '#1F5C3F',
                'icons' => [
                    ['src' => '/icons/guyub-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icons/guyub-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icons/guyub-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                ],
            ], headers: [
                'Content-Type' => 'application/manifest+json',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }
}
