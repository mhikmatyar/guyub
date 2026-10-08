<?php

namespace App\Services;

use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
use App\Models\Contribution;
use App\Models\PatrolSession;
use App\Services\Cash\CashDateGuard;

/**
 * Data halaman info kas untuk warga (PRD F-12): hanya angka total perumahan.
 * Tidak ada nama penghuni, nomor rumah, saldo, atau tunggakan per rumah yang keluar dari sini.
 */
class PublicInfoService
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly CashService $cash,
        private readonly CashDateGuard $dates,
        private readonly WhatsAppMessageBuilder $whatsapp,
    ) {}

    /**
     * Bulan yang boleh dilihat warga: bulan berjalan dan bulan yang sudah tutup buku, terbaru dulu.
     *
     * @return list<string> "YYYY-MM"
     */
    public function months(): array
    {
        $current = $this->dates->today()->format('Y-m');
        $closed = BookClosing::query()->pluck('month')->all();

        return array_values(array_filter(
            $this->reports->months(),
            fn (string $month) => $month === $current || in_array($month, $closed, true),
        ));
    }

    /**
     * Ringkasan kas satu bulan. Angkanya sama dengan laporan kas bendahara
     * (bulan tertutup membaca potret tutup buku).
     *
     * @return array<string, mixed>
     */
    public function overview(string $month): array
    {
        $report = $this->reports->cashMonthly($month);

        return [
            'month' => $month,
            'is_current' => $month === $this->dates->today()->format('Y-m'),
            'closing' => [
                'closed' => $report['closing']['closed'],
                'closed_at' => $report['closing']['closed_at'],
                'revised' => $report['closing']['revised'],
            ],
            'summary' => $report['summary'],
            // Cicilan pinjaman ke kas lain; sudah termasuk di dalam pengeluaran.
            'loan_repayments' => $this->cash->monthSummary($month)->out(CashKind::LoanRepayment),
            'income_nights' => $report['income_nights'],
            'usage' => array_map(fn (array $item) => ['name' => $item['name'], 'amount' => $item['amount'], 'percent' => $item['percent']], $report['usage']),
            'policy_notes' => array_values(array_map(fn (array $note) => $note['body'], $report['policy_notes'])),
            'loans' => array_map(fn (array $loan) => ['lender' => $loan['lender'], 'purpose' => $loan['purpose'], 'outstanding' => $loan['outstanding']], $report['loans']),
        ];
    }

    /**
     * Laporan harian terakhir: ringkasan sesi ronda terakhir yang sudah diserahkan.
     *
     * @return array{date: string, group: string, total: int, houses_paid: int, houses_empty: int, status: string}|null
     */
    public function lastDaily(): ?array
    {
        $session = PatrolSession::query()
            ->whereIn('status', [PatrolSessionStatus::Submitted, PatrolSessionStatus::Confirmed])
            ->whereDate('date', '<=', $this->dates->today()->toDateString())
            ->with('group')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->first();

        if ($session === null) {
            return null;
        }

        $amounts = Contribution::query()->where('patrol_session_id', $session->getKey())->pluck('amount');

        return [
            'date' => $session->date->toDateString(),
            'group' => $session->group?->display_name ?? 'Ronda',
            'total' => (int) $amounts->sum(),
            'houses_paid' => $amounts->filter(fn (int $amount) => $amount > 0)->count(),
            'houses_empty' => $amounts->filter(fn (int $amount) => $amount === 0)->count(),
            'status' => $this->whatsapp->statusLabels()[$session->status->value] ?? '-',
        ];
    }

    /**
     * Laporan kas bulanan versi warga untuk PDF: sama dengan laporan bendahara, tetapi keterangan
     * setoran langsung tidak menyebut rumah mana yang menyetor.
     *
     * @return array<string, mixed>
     */
    public function cashReport(string $month): array
    {
        $report = $this->reports->cashMonthly($month);

        $report['rows'] = array_map(function (array $row): array {
            if (($row['kind'] ?? null) === CashKind::DirectDeposit->value) {
                $row['description'] = 'Setoran langsung warga';
            }

            return $row;
        }, $report['rows']);

        return $report;
    }
}
