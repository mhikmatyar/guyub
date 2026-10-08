<?php

namespace App\Http\Controllers\Report;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Format;
use App\Support\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ekspor PDF laporan (F-09): laporan kas bulanan, rekap penghuni, dan laporan tahunan.
 * Datanya dari ReportService yang sama dengan halaman layar, jadi angkanya selalu sama.
 */
class ReportPdfController extends Controller
{
    private const MEMORY_LIMIT = '512M';

    public function __construct(
        private readonly ReportService $reports,
        private readonly TenantContext $context,
    ) {}

    public function cash(string $month): Response
    {
        $this->assertMonth($month);

        return $this->pdf('reports.pdf.cash', [
            'report' => $this->reports->cashMonthly($month),
            'treasurer' => User::query()->where('is_active', true)->get()->first(fn (User $user) => $user->hasRole(Role::Treasurer))?->name,
        ], "laporan-kas-{$month}");
    }

    public function residents(Request $request, string $month): Response
    {
        $this->assertMonth($month);
        $report = $this->reports->residentMonthly($month, $request->query('blok'));

        return $this->pdf('reports.pdf.residents', ['report' => $report], "rekap-penghuni-{$month}".($report['block'] ? '-blok-'.strtolower($report['block']) : ''));
    }

    public function yearly(Request $request, string $year): Response
    {
        abort_unless(in_array((int) $year, $this->reports->years(), true), 404, 'Laporan tahun itu tidak tersedia.');
        $report = $this->reports->yearly((int) $year, $request->query('blok'));

        return $this->pdf('reports.pdf.yearly', ['report' => $report], "laporan-tahunan-{$year}".($report['block'] ? '-blok-'.strtolower($report['block']) : ''), 'landscape');
    }

    /**
     * Data bersama semua templat PDF (dipakai juga test untuk memeriksa isi HTML-nya).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(array $data): array
    {
        $tenant = $this->context->require();
        $logo = $tenant->logoPath();

        return [
            ...$data,
            'tenantName' => $tenant->name,
            // Logo ditanam sebagai data URI: dompdf tidak mengambil gambar lewat jaringan.
            'logo' => $logo !== null && Storage::exists($logo)
                ? 'data:'.(Storage::mimeType($logo) ?: 'image/png').';base64,'.base64_encode(Storage::get($logo))
                : null,
            'printedAt' => Format::dateLong(now($tenant->timezone)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function pdf(string $view, array $data, string $name, string $orientation = 'portrait'): Response
    {
        $slug = $this->context->require()->slug;

        // dompdf boros memori untuk tabel besar (matriks tahunan 100 rumah ± 150 MB), di atas batas
        // bawaan PHP 128 MB. Batas dinaikkan hanya selama PDF dibuat, lalu dikembalikan (worker Octane tetap).
        $previousLimit = ini_set('memory_limit', self::MEMORY_LIMIT);

        try {
            return Pdf::loadView($view, $this->viewData($data))
                ->setPaper('a4', $orientation)
                // Hanya huruf yang dipakai yang ditanam: berkas ±50 KB, bukan ±1 MB.
                ->setOption('enable_font_subsetting', true)
                ->download("{$name}-{$slug}.pdf");
        } finally {
            if ($previousLimit !== false) {
                ini_set('memory_limit', $previousLimit);
            }
        }
    }

    private function assertMonth(string $month): void
    {
        abort_unless(in_array($month, $this->reports->months(), true), 404, 'Laporan bulan itu tidak tersedia.');
    }
}
