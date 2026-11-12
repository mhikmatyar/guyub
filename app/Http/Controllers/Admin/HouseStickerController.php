<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\House;
use App\Services\ReportPdfService;
use App\Support\HouseQr;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cetak stiker QR rumah (T-69, F-04): satu stiker per rumah, ditempel di tabung jimpitan.
 * Semua rumah (termasuk yang sedang kosong, karena penghuni bisa datang) atau satu blok (?blok=).
 */
class HouseStickerController extends Controller
{
    public function __invoke(Request $request, TenantContext $context, ReportPdfService $pdf): Response
    {
        $tenant = $context->require();
        $houses = House::query()->get()->sortBy('code', SORT_NATURAL)->values();
        $blocks = $houses->pluck('block')->unique()->sort(SORT_NATURAL)->values();

        $block = $request->string('blok')->trim()->upper()->toString();
        $block = $blocks->contains($block) ? $block : null;

        $stickers = $houses
            ->when($block !== null, fn ($all) => $all->where('block', $block)->values())
            ->map(fn (House $house) => [
                'code' => $house->code,
                'block' => $house->block,
                'qr' => HouseQr::png(HouseQr::url($tenant, $house)),
            ])
            ->all();

        return $pdf->download('reports.pdf.house-stickers', ['stickers' => $stickers, 'block' => $block], 'stiker-qr'.($block ? '-blok-'.strtolower($block) : ''));
    }
}
