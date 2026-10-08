<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Services\ReportPdfService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ekspor PDF laporan (F-09): laporan kas bulanan, rekap penghuni, dan laporan tahunan.
 * Datanya dari ReportService yang sama dengan halaman layar, jadi angkanya selalu sama.
 */
class ReportPdfController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportPdfService $pdf,
    ) {}

    public function cash(string $month): Response
    {
        $this->assertMonth($month);

        return $this->pdf->download('reports.pdf.cash', [
            'report' => $this->reports->cashMonthly($month),
            'treasurer' => $this->pdf->treasurerName(),
        ], "laporan-kas-{$month}");
    }

    public function residents(Request $request, string $month): Response
    {
        $this->assertMonth($month);
        $report = $this->reports->residentMonthly($month, $request->query('blok'));

        return $this->pdf->download('reports.pdf.residents', ['report' => $report], "rekap-penghuni-{$month}".($report['block'] ? '-blok-'.strtolower($report['block']) : ''));
    }

    public function yearly(Request $request, string $year): Response
    {
        abort_unless(in_array((int) $year, $this->reports->years(), true), 404, 'Laporan tahun itu tidak tersedia.');
        $report = $this->reports->yearly((int) $year, $request->query('blok'));

        return $this->pdf->download('reports.pdf.yearly', ['report' => $report], "laporan-tahunan-{$year}".($report['block'] ? '-blok-'.strtolower($report['block']) : ''), 'landscape');
    }

    /**
     * Data bersama semua templat PDF (dipakai juga test untuk memeriksa isi HTML-nya).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(array $data): array
    {
        return $this->pdf->viewData($data);
    }

    private function assertMonth(string $month): void
    {
        abort_unless(in_array($month, $this->reports->months(), true), 404, 'Laporan bulan itu tidak tersedia.');
    }
}
