<?php

namespace App\Services;

use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\PatrolSession;
use App\Services\Cash\CashDateGuard;
use Carbon\CarbonImmutable;

/**
 * Penyusun laporan (PRD F-09). Semua angka berasal dari transaksi lewat service perhitungan
 * (CashService, BalanceService, LoanService); kelas ini hanya menyusunnya menjadi bentuk laporan.
 * Bulan yang bukunya sudah ditutup dan belum dikoreksi memakai angka potret saat ditutup.
 */
class ReportService
{
    public function __construct(
        private readonly CashDateGuard $dates,
        private readonly CashService $cash,
        private readonly LoanService $loans,
        private readonly BookClosingService $closings,
        private readonly PatrolSessionService $sessions,
    ) {}

    /**
     * Bulan yang punya laporan: dari bulan pertama pembukuan sampai bulan ini, terbaru dulu.
     *
     * @return list<string> "YYYY-MM"
     */
    public function months(): array
    {
        $first = $this->closings->firstMonth();
        $months = [];

        for ($month = $this->dates->today()->startOfMonth(); $month->format('Y-m') >= $first && count($months) < 60; $month = $month->subMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months === [] ? [$this->dates->today()->format('Y-m')] : $months;
    }

    /**
     * Status tutup buku suatu bulan untuk label laporan.
     *
     * @return array{closed: bool, closed_at: ?string, revised: bool, revised_at: ?string, from_snapshot: bool}
     */
    public function closingLabel(string $month): array
    {
        $closing = BookClosing::query()->where('month', $month)->first();

        return [
            'closed' => $closing !== null,
            'closed_at' => $closing?->closed_at?->toIso8601String(),
            'revised' => $closing?->isRevised() ?? false,
            'revised_at' => $closing?->revised_at?->toIso8601String(),
            // Potret dipakai selama bulan itu belum dikoreksi setelah ditutup.
            'from_snapshot' => $closing !== null && ! $closing->isRevised(),
        ];
    }

    /**
     * Laporan kas bulanan format buku kas bendahara: Tanggal · Keterangan · Masuk · Keluar · Saldo,
     * ditutup ringkasan, penggunaan dana, dan sisa pinjaman.
     *
     * @return array<string, mixed>
     */
    public function cashMonthly(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth()->startOfDay();
        $today = $this->dates->today();
        $ledger = $this->cash->monthLedger($month);
        $label = $this->closingLabel($month);
        $closing = $label['from_snapshot'] ? BookClosing::query()->where('month', $month)->first() : null;
        $categories = ExpenseCategory::query()->pluck('name', 'id');

        $rows = [];

        foreach ($ledger->entries as $index => $entry) {
            $rows[] = [
                'key' => "t{$entry->transactionId}",
                'date' => $entry->date->toDateString(),
                'order' => $index,
                'description' => $entry->kind === CashKind::Expense && isset($categories[$entry->expenseCategoryId])
                    ? "{$categories[$entry->expenseCategoryId]}: {$entry->description}"
                    : $entry->description,
                'in' => $entry->in,
                'out' => $entry->out,
                'balance' => $entry->balanceAfter,
                'type' => $entry->out > 0 ? 'out' : 'in',
            ];
        }

        // Malam tanpa uang masuk ikut tampil di tanggalnya (PRD F-09): yang dicatat tidak ada ronda
        // beserta alasannya, dan yang terlewat tanpa keterangan.
        $noSession = PatrolSession::query()
            ->where('status', PatrolSessionStatus::NoSession)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get();

        foreach ($noSession as $night) {
            $rows[] = $this->nightRow("n{$night->id}", $night->date->toDateString(), 'Tidak ada setoran — '.$night->no_session_reason);
        }

        foreach ($this->sessions->missedNights(400) as $date) {
            if (str_starts_with($date, $month)) {
                $rows[] = $this->nightRow("m{$date}", $date, 'Tidak ada setoran — belum ada keterangan');
            }
        }

        // Urut tanggal; dalam satu tanggal transaksi mengikuti urutan buku kas, baris malam di akhir.
        usort($rows, fn (array $a, array $b) => [$a['date'], $a['order']] <=> [$b['date'], $b['order']]);

        $usage = $this->usage($start, $end);
        $lastDay = $end->toDateString() < $today->toDateString() ? $end : $today;
        $nights = max(0, (int) $start->diffInDays($lastDay) + 1);

        return [
            'month' => $month,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'closing' => $label,
            'opening_balance' => $closing->snapshot['cash']['opening_balance'] ?? $ledger->openingBalance,
            'rows' => array_map(fn (array $row) => array_diff_key($row, ['order' => true]), $rows),
            'summary' => [
                'opening' => $closing->snapshot['cash']['opening_balance'] ?? $ledger->openingBalance,
                'in' => $closing->snapshot['cash']['total_in'] ?? $ledger->totalIn,
                'out' => $closing->snapshot['cash']['total_out'] ?? $ledger->totalOut,
                'closing' => $closing->snapshot['cash']['closing_balance'] ?? $ledger->closingBalance,
            ],
            // Sisa pinjaman per akhir bulan itu (bulan berjalan: per hari ini).
            'loans' => $closing->snapshot['loans'] ?? $this->loansAsOf($lastDay),
            'usage' => $usage,
            'income_nights' => [
                'with' => CashTransaction::query()
                    ->where('kind', CashKind::PatrolDeposit)
                    ->whereDate('date', '>=', $start->toDateString())
                    ->whereDate('date', '<=', $end->toDateString())
                    ->distinct()
                    ->count('date'),
                'of' => $month > $today->format('Y-m') ? 0 : $nights,
            ],
        ];
    }

    /**
     * Pengeluaran biasa per kategori dalam rentang tanggal, dengan persentase. Pinjaman tidak ikut.
     *
     * @return list<array{name: string, amount: int, percent: int}>
     */
    public function usage(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $expenses = CashTransaction::query()
            ->where('kind', CashKind::Expense)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->with('expenseCategory:id,name')
            ->get();
        $total = (int) $expenses->sum('amount');

        if ($total === 0) {
            return [];
        }

        return $expenses
            ->groupBy(fn (CashTransaction $expense) => $expense->expenseCategory?->name ?? 'Tanpa kategori')
            ->map(fn ($group, string $name) => ['name' => $name, 'amount' => (int) $group->sum('amount'), 'percent' => (int) round($group->sum('amount') * 100 / $total)])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * Pinjaman yang masih bersisa per suatu tanggal.
     *
     * @return list<array{id: int, lender: string, purpose: string, principal: int, outstanding: int}>
     */
    public function loansAsOf(CarbonImmutable $date): array
    {
        $loans = Loan::query()->whereDate('borrowed_on', '<=', $date->toDateString())->orderBy('borrowed_on')->orderBy('id')->get();
        $outstanding = $this->loans->outstandingOf($loans, $date);

        return $loans
            ->map(fn (Loan $loan) => ['id' => $loan->id, 'lender' => $loan->lender_name, 'purpose' => $loan->purpose, 'principal' => $loan->principal, 'outstanding' => $outstanding[$loan->id]])
            ->filter(fn (array $loan) => $loan['outstanding'] > 0)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function nightRow(string $key, string $date, string $description): array
    {
        return ['key' => $key, 'date' => $date, 'order' => PHP_INT_MAX, 'description' => $description, 'in' => 0, 'out' => 0, 'balance' => null, 'type' => 'night'];
    }
}
