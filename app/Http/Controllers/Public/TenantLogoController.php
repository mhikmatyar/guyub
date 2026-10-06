<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menyajikan logo perumahan dari disk penyimpanan (tanpa login: dipakai di
 * halaman login, halaman warga, dan laporan).
 */
class TenantLogoController extends Controller
{
    public function __invoke(TenantContext $context): StreamedResponse
    {
        $path = $context->require()->logoPath();

        abort_if($path === null || ! Storage::exists($path), 404);

        return Storage::response($path, headers: [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
