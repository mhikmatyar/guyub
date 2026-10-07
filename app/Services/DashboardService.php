<?php

namespace App\Services;

use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Services\Cash\CashDateGuard;
use App\Support\PatrolAccess;

/**
 * Ringkasan untuk beranda bendahara dan dashboard admin (PRD F-08). Satu sumber angka untuk
 * keduanya, supaya selalu konsisten. Kelas ini hanya mengumpulkan hasil service lain
 * (kas, saldo penghuni, sesi, pinjaman); tidak ada rumus saldo di sini.
 */
class DashboardService
{
    /** Berapa rumah menunggak yang ditampilkan di beranda. */
    public const TOP_ARREARS = 3;

    public function __construct(
        private readonly CashDateGuard $dates,
        private readonly CashService $cash,
        private readonly BalanceService $balances,
        private readonly PatrolSessionService $sessions,
        private readonly LoanService $loans,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $today = $this->dates->today();
        $month = $today->format('Y-m');
        $monthSummary = $this->cash->monthSummary($month);
        $todaySummary = $this->cash->summary($today, $today);

        return [
            'today' => $today->toDateString(),
            'month' => $month,
            'cash' => [
                'balance' => $this->cash->balanceAsOf($today),
                // Pemasukan jimpitan warga saja (ronda + setoran langsung); pinjaman dan saldo awal tidak dihitung.
                'in_today' => $todaySummary->jimpitanIncome,
                'in_month' => $monthSummary->jimpitanIncome,
                'out_month' => $monthSummary->totalOut,
                // Perubahan saldo kas sepanjang bulan ini (semua masuk − semua keluar).
                'month_change' => $monthSummary->totalIn - $monthSummary->totalOut,
            ],
            'tonight' => $this->tonight(),
            'attention' => [
                'waiting' => $this->sessionsWith(PatrolSessionStatus::Submitted),
                'differences' => $this->openDifferences(),
                'missed' => $this->sessions->missedNights(),
            ],
            'arrears' => $this->arrears(),
            'houses' => $this->houses(),
            'loans' => $this->loans->activeSummary(),
            'isEmpty' => ! CashTransaction::query()->exists() && ! PatrolSession::query()->exists(),
        ];
    }

    /**
     * Rincian tambahan untuk kartu angka dashboard admin (catatan kaki tiap kartu).
     *
     * @return array<string, mixed>
     */
    public function monthDetails(): array
    {
        $today = $this->dates->today();
        $start = $today->startOfMonth();
        $summary = $this->cash->monthSummary($today->format('Y-m'));

        $expenses = CashTransaction::query()
            ->where('kind', CashKind::Expense)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $today->toDateString())
            ->with('expenseCategory:id,name')
            ->get();
        $expenseTotal = (int) $expenses->sum('amount');

        $occupiedIds = Occupancy::query()->activeOn($today)->pluck('house_id');

        return [
            'opening_balance' => $summary->openingBalance,
            'patrol_deposits' => $summary->in(CashKind::PatrolDeposit),
            'direct_deposits' => $summary->in(CashKind::DirectDeposit),
            // Malam di bulan ini yang sudah ada uang masuknya.
            'income_nights' => CashTransaction::query()
                ->where('kind', CashKind::PatrolDeposit)
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $today->toDateString())
                ->distinct()
                ->count('date'),
            'out_count' => CashTransaction::query()
                ->where('direction', 'out')
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $today->toDateString())
                ->count(),
            'usage' => $expenseTotal === 0 ? [] : $expenses
                ->groupBy(fn (CashTransaction $expense) => $expense->expenseCategory?->name ?? 'Tanpa kategori')
                ->map(fn ($group, string $name) => ['name' => $name, 'percent' => (int) round($group->sum('amount') * 100 / $expenseTotal)])
                ->sortByDesc('percent')
                ->take(2)
                ->values()
                ->all(),
            'vacant_codes' => House::query()->whereNotIn('id', $occupiedIds)->get()->sortBy('code', SORT_NATURAL)->pluck('code')->take(3)->values()->all(),
        ];
    }

    /**
     * Pemasukan jimpitan per malam untuk bulan berjalan (grafik batang dashboard admin).
     *
     * @return list<array{date: string, amount: int, state: string}> state: paid | none (tanpa sesi/keterangan) | no_session | future
     */
    public function nightlyIncome(): array
    {
        $today = $this->dates->today();
        $tonight = $this->sessions->nightDate()->toDateString();
        $start = $today->startOfMonth();
        $end = $today->endOfMonth()->startOfDay();

        $sessions = PatrolSession::query()
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get()
            ->keyBy(fn (PatrolSession $session) => $session->date->toDateString());

        $bars = [];

        for ($day = $start; $day->toDateString() <= $end->toDateString(); $day = $day->addDay()) {
            $date = $day->toDateString();
            $session = $sessions->get($date);

            $bars[] = [
                'date' => $date,
                // Sebelum dikunci, yang tampil total catatan petugas; setelah dikunci, uang yang diterima.
                'amount' => $session === null ? 0 : (int) ($session->received_amount ?? $session->recorded_total),
                'state' => match (true) {
                    $date > $tonight => 'future',
                    $session === null => $date === $tonight ? 'future' : 'none',
                    $session->status === PatrolSessionStatus::NoSession => 'no_session',
                    default => 'paid',
                },
            ];
        }

        return $bars;
    }

    /**
     * @return array<string, mixed>
     */
    private function tonight(): array
    {
        $night = $this->sessions->nightDate();
        $session = $this->sessions->sessionOn($night);
        $scheduled = PatrolAccess::loginableGroups($night)->get()->firstWhere('weekday', $night->dayOfWeek);
        $occupied = Occupancy::query()->activeOn($night)->distinct()->count('house_id');
        $hasRecords = $session !== null && $session->status !== PatrolSessionStatus::NoSession;

        return [
            'date' => $night->toDateString(),
            // none = belum mulai · open = berjalan · submitted = menunggu serah terima · confirmed = selesai
            'status' => $session?->status->value ?? 'none',
            'session_id' => $hasRecords ? $session->id : null,
            'group' => $session?->group?->display_name ?? ($session === null ? $scheduled?->display_name : null),
            'checked' => $hasRecords ? $session->contributions()->count() : 0,
            'houses' => $occupied,
            'total' => $hasRecords ? (int) $session->contributions()->sum('amount') : 0,
            'reason' => $session?->no_session_reason,
        ];
    }

    /**
     * @return list<array{id: int, date: string, group: ?string, total: int}>
     */
    private function sessionsWith(PatrolSessionStatus $status): array
    {
        return PatrolSession::query()
            ->where('status', $status)
            ->with('group')
            ->orderBy('date')
            ->get()
            ->map(fn (PatrolSession $session) => [
                'id' => $session->id,
                'date' => $session->date->toDateString(),
                'group' => $session->group?->display_name,
                'total' => $session->recorded_total,
            ])
            ->all();
    }

    /**
     * Selisih yang belum diselesaikan: sesi berselisih di bulan yang bukunya belum ditutup.
     * Menutup buku bulan itu berarti selisihnya sudah diterima apa adanya.
     *
     * @return list<array{id: int, date: string, group: ?string, difference: int, note: ?string}>
     */
    private function openDifferences(): array
    {
        $closed = BookClosing::query()->pluck('month')->flip();

        return PatrolSession::query()
            ->where('status', PatrolSessionStatus::Confirmed)
            ->where('difference', '!=', 0)
            ->with('group')
            ->orderByDesc('date')
            ->get()
            ->reject(fn (PatrolSession $session) => $closed->has($session->date->format('Y-m')))
            ->map(fn (PatrolSession $session) => [
                'id' => $session->id,
                'date' => $session->date->toDateString(),
                'group' => $session->group?->display_name,
                'difference' => $session->difference,
                'note' => $session->difference_note,
            ])
            ->values()
            ->all();
    }

    /**
     * Penghuni aktif yang menunggak, dari tunggakan terbesar.
     *
     * @return array{count: int, total: int, top: list<array{house_id: int, code: string, resident: string, balance: int}>}
     */
    private function arrears(): array
    {
        $today = $this->dates->today();
        $occupancies = Occupancy::query()->activeOn($today)->with('house:id,block,number,code')->get();
        $balances = $this->balances->balances($occupancies, $today);

        $rows = $occupancies
            ->map(fn (Occupancy $occupancy) => [
                'house_id' => $occupancy->house_id,
                'code' => $occupancy->house->code,
                'resident' => $occupancy->resident_name,
                'balance' => $balances[$occupancy->id]->balance,
            ])
            ->filter(fn (array $row) => $row['balance'] < 0)
            // Tunggakan terbesar dulu; yang sama besar urut kode rumah supaya urutannya tetap.
            ->sort(fn (array $a, array $b) => [$a['balance'], $a['code']] <=> [$b['balance'], $b['code']])
            ->values();

        return [
            'count' => $rows->count(),
            'total' => (int) -$rows->sum('balance'),
            'top' => $rows->take(self::TOP_ARREARS)->all(),
        ];
    }

    /**
     * @return array{total: int, occupied: int, vacant: int}
     */
    private function houses(): array
    {
        $total = House::query()->count();
        $occupied = Occupancy::query()->activeOn($this->dates->today())->distinct()->count('house_id');

        return ['total' => $total, 'occupied' => $occupied, 'vacant' => max(0, $total - $occupied)];
    }
}
