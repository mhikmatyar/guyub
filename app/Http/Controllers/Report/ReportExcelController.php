<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Services\ReportExcelService;
use App\Services\ReportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Ekspor Excel laporan (F-09): laporan kas bulanan, rekap penghuni, dan laporan tahunan.
 * Datanya dari ReportService yang sama dengan halaman layar dan PDF.
 */
class ReportExcelController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportExcelService $excel,
        private readonly TenantContext $context,
    ) {}

    public function cash(string $month): BinaryFileResponse
    {
        $this->assertMonth($month);

        return $this->download($this->excel->cash($this->reports->cashMonthly($month), $this->tenantName()), "laporan-kas-{$month}");
    }

    public function residents(Request $request, string $month): BinaryFileResponse
    {
        $this->assertMonth($month);
        $report = $this->reports->residentMonthly($month, $request->query('blok'));

        return $this->download($this->excel->residents($report, $this->tenantName()), "rekap-penghuni-{$month}".$this->blockSuffix($report['block']));
    }

    public function yearly(Request $request, string $year): BinaryFileResponse
    {
        abort_unless(in_array((int) $year, $this->reports->years(), true), 404, 'Laporan tahun itu tidak tersedia.');
        $report = $this->reports->yearly((int) $year, $request->query('blok'));

        return $this->download($this->excel->yearly($report, $this->tenantName()), "laporan-tahunan-{$year}".$this->blockSuffix($report['block']));
    }

    /**
     * @param  list<array<string, mixed>>  $sheets
     */
    private function download(array $sheets, string $name): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'guyub-xlsx-');
        $this->excel->write($path, $sheets, $name);

        return response()
            ->download($path, "{$name}-{$this->context->require()->slug}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    private function tenantName(): string
    {
        return $this->context->require()->name;
    }

    private function blockSuffix(?string $block): string
    {
        return $block ? '-blok-'.strtolower($block) : '';
    }

    private function assertMonth(string $month): void
    {
        abort_unless(in_array($month, $this->reports->months(), true), 404, 'Laporan bulan itu tidak tersedia.');
    }
}
