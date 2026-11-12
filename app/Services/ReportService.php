<?php

namespace App\Services;

use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Services\Cash\CashDateGuard;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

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
        private readonly BalanceService $balances,
        private readonly TenantContext $context,
        private readonly FundUsageService $funds,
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
                'kind' => $entry->kind->value,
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
            'policy_notes' => $this->funds->policyNotes($start, $lastDay),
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

    /** Kolom angka rekap penghuni (PRD F-09), dipakai juga untuk baris total. */
    private const RESIDENT_COLUMNS = ['opening_balance', 'contributed', 'obligation', 'closing_balance', 'paid_days', 'covered_days', 'arrears_days'];

    /**
     * Rekap penghuni bulanan: satu baris per penghuni yang tinggal di bulan itu, dengan tujuh kolom PRD
     * (saldo awal, total setor, total kewajiban, saldo akhir, hari setor, kosong tertutup saldo, kosong menunggak) + total.
     * Bulan berjalan dihitung sampai hari ini; bulan tertutup yang belum dikoreksi membaca potret.
     *
     * @return array<string, mixed>
     */
    public function residentMonthly(string $month, ?string $block = null): array
    {
        $label = $this->closingLabel($month);
        $closing = $label['from_snapshot'] ? BookClosing::query()->where('month', $month)->first() : null;

        $houses = isset($closing->snapshot['occupancies']) ? $this->housesByCode() : [];
        $rows = isset($closing->snapshot['occupancies'])
            ? collect($closing->snapshot['occupancies'])->map(fn (array $row) => $this->residentRow($row, $houses))
            : $this->liveResidentRows($month);

        $blocks = $rows->pluck('block')->unique()->sort(SORT_NATURAL)->values();
        $block = $blocks->contains($block) ? $block : null;
        $rows = ($block === null ? $rows : $rows->where('block', $block))->values();

        $totals = [];

        foreach (self::RESIDENT_COLUMNS as $column) {
            $totals[$column] = (int) $rows->sum($column);
        }

        return [
            'month' => $month,
            'closing' => $label,
            'blocks' => $blocks->all(),
            'block' => $block,
            'rows' => $rows->all(),
            'totals' => $totals,
        ];
    }

    /**
     * Rincian satu rumah untuk satu bulan: ringkasan dan klasifikasi tiap hari, per penghuni
     * yang tinggal di bulan itu (biasanya satu; dua bila berganti penghuni di tengah bulan).
     *
     * @return array<string, mixed>
     */
    public function residentDetail(string $month, House $house): array
    {
        [$start, $end] = $this->range($month);
        $upTo = $this->upTo($end);

        $occupancies = Occupancy::query()
            ->where('house_id', $house->getKey())
            ->whereDate('starts_on', '<=', $upTo->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start->toDateString()))
            ->orderBy('starts_on')
            ->get();
        $summaries = $this->balances->monthlySummariesUpTo($occupancies, $month, $upTo);

        return [
            'month' => $month,
            'closing' => $this->closingLabel($month),
            'house' => ['id' => $house->id, 'code' => $house->code, 'block' => $house->block],
            'residents' => $occupancies->map(function (Occupancy $occupancy) use ($summaries): array {
                $summary = $summaries[$occupancy->id]->toArray();

                return [
                    'resident' => $occupancy->resident_name,
                    'starts_on' => $occupancy->starts_on->toDateString(),
                    'ends_on' => $occupancy->ends_on?->toDateString(),
                    'summary' => array_diff_key($summary, ['days' => true]),
                    'days' => $summary['days'],
                ];
            })->all(),
        ];
    }

    /**
     * Rekap harian: satu baris per malam di bulan itu (sampai malam ini), dengan kelompok yang bertugas,
     * total catatan, uang diterima, dan selisih. Malam tanpa ronda tampil beserta alasannya.
     *
     * @return array<string, mixed>
     */
    public function daily(string $month): array
    {
        [$start, $end] = $this->range($month);
        $tonight = $this->sessions->nightDate();
        $goLive = $this->closings->firstMonth() === $month ? $this->goLiveDate() : null;
        $from = $goLive !== null && $goLive->toDateString() > $start->toDateString() ? $goLive : $start;
        $to = $end->toDateString() < $tonight->toDateString() ? $end : CarbonImmutable::parse($tonight->toDateString());

        $sessions = PatrolSession::query()
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->with(['group', 'attendees' => fn ($query) => $query->orderBy('name')])
            ->withCount(['contributions as houses_paid' => fn ($query) => $query->where('amount', '>', 0)])
            ->withSum('contributions as contributions_total', 'amount')
            ->get()
            ->keyBy(fn (PatrolSession $session) => $session->date->toDateString());

        $rows = [];

        for ($day = $from; $day->toDateString() <= $to->toDateString(); $day = $day->addDay()) {
            $date = $day->toDateString();
            $session = $sessions->get($date);
            $isNight = $session !== null && $session->status !== PatrolSessionStatus::NoSession;
            $locked = $session?->status === PatrolSessionStatus::Confirmed;

            $rows[] = [
                'date' => $date,
                // none = tanpa sesi maupun keterangan (malam ini: belum mulai)
                'status' => $session?->status->value ?? 'none',
                'session_id' => $isNight ? $session->id : null,
                'group' => $isNight ? ($session->group?->display_name ?? 'Sesi pengganti') : null,
                'attendees' => $isNight ? $session->attendees->pluck('name')->all() : [],
                'houses_paid' => $isNight ? $session->houses_paid : 0,
                'recorded' => $isNight ? ($locked ? $session->recorded_total : (int) $session->contributions_total) : 0,
                'received' => $locked ? $session->received_amount : null,
                'difference' => $locked ? $session->difference : null,
                'difference_note' => $locked ? $session->difference_note : null,
                'reason' => $session?->no_session_reason,
                'tonight' => $date === $tonight->toDateString(),
            ];
        }

        $rows = collect($rows);

        return [
            'month' => $month,
            'closing' => $this->closingLabel($month),
            'rows' => $rows->all(),
            'totals' => [
                'nights' => $rows->whereNotNull('session_id')->count(),
                'recorded' => (int) $rows->sum('recorded'),
                'received' => (int) $rows->sum('received'),
                'difference' => (int) $rows->sum('difference'),
            ],
        ];
    }

    /**
     * Tahun yang punya laporan, terbaru dulu.
     *
     * @return list<int>
     */
    public function years(): array
    {
        return array_values(array_unique(array_map(fn (string $month) => (int) substr($month, 0, 4), $this->months())));
    }

    /**
     * Laporan tahunan (PRD F-09): kas tahunan (saldo awal, pemasukan ronda & langsung, pengeluaran per
     * kategori, saldo akhir, serta ringkasan tiap bulan) dan matriks 12 bulan per penghuni
     * (setor & saldo akhir tiap bulan) + total tahun. Bulan di luar pembukuan dibiarkan kosong.
     *
     * @return array<string, mixed>
     */
    public function yearly(int $year, ?string $block = null): array
    {
        $available = array_flip($this->months());
        $months = [];

        foreach (range(1, 12) as $number) {
            $month = sprintf('%04d-%02d', $year, $number);
            $months[$month] = isset($available[$month]);
        }

        $active = array_keys(array_filter($months));
        $today = $this->dates->today();
        $from = CarbonImmutable::createFromFormat('!Y-m', $active[0] ?? sprintf('%04d-01', $year))->startOfMonth();
        $to = $this->upTo(CarbonImmutable::createFromFormat('!Y-m', $active[count($active) - 1] ?? sprintf('%04d-12', $year))->endOfMonth()->startOfDay());

        /* ---------- Kas ---------- */

        $summary = $this->cash->summary($from, $to);
        $cashMonths = [];

        foreach ($months as $month => $isActive) {
            $monthly = $isActive ? $this->cash->monthSummary($month) : null;
            $cashMonths[] = [
                'month' => $month,
                'opening' => $monthly?->openingBalance,
                'in' => $monthly?->totalIn,
                'out' => $monthly?->totalOut,
                'closing' => $monthly?->closingBalance,
                'closed' => $isActive && $this->dates->isClosed($month),
            ];
        }

        /* ---------- Penghuni ---------- */

        $occupancies = Occupancy::query()
            ->whereDate('starts_on', '<=', $to->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from->toDateString()))
            ->with('house:id,block,number,code')
            ->get()
            ->sortBy(fn (Occupancy $occupancy) => $occupancy->house->code, SORT_NATURAL)
            ->values();

        $blocks = $occupancies->pluck('house.block')->unique()->sort(SORT_NATURAL)->values();
        $block = $blocks->contains($block) ? $block : null;
        $occupancies = ($block === null ? $occupancies : $occupancies->filter(fn (Occupancy $occupancy) => $occupancy->house->block === $block))->values();

        $cells = [];
        // Satu lintasan untuk semua bulan (jumlah query tidak bertambah per bulan).
        $summaries = $this->balances->monthlySummariesForMonths($occupancies, $active, $to);

        foreach ($active as $month) {
            [$start, $end] = $this->range($month);
            $upTo = $this->upTo($end);
            // Hanya penghuni yang tinggal di bulan itu yang punya angka; lainnya kosong.
            $living = $occupancies->filter(fn (Occupancy $occupancy) => $occupancy->starts_on->toDateString() <= $upTo->toDateString()
                && ($occupancy->ends_on === null || $occupancy->ends_on->toDateString() >= $start->toDateString()));

            foreach ($living as $occupancy) {
                $monthly = $summaries[$month][$occupancy->id];
                $cells[$occupancy->id][$month] = ['contributed' => $monthly->contributed, 'obligation' => $monthly->obligation, 'closing_balance' => $monthly->closingBalance];
            }
        }

        $rows = $occupancies->map(function (Occupancy $occupancy) use ($cells, $months): array {
            $own = $cells[$occupancy->id] ?? [];
            $last = $own === [] ? null : $own[array_key_last($own)];

            return [
                'house_id' => $occupancy->house_id,
                'house' => $occupancy->house->code,
                'resident' => $occupancy->resident_name,
                'months' => array_map(fn (string $month) => isset($own[$month]) ? ['contributed' => $own[$month]['contributed'], 'closing_balance' => $own[$month]['closing_balance']] : null, array_keys($months)),
                'contributed' => array_sum(array_column($own, 'contributed')),
                'obligation' => array_sum(array_column($own, 'obligation')),
                // Saldo akhir tahun = saldo akhir bulan terakhir penghuni itu tercatat.
                'closing_balance' => $last['closing_balance'] ?? 0,
            ];
        });

        return [
            'year' => $year,
            'months' => array_keys($months),
            'through' => $to->toDateString(),
            'blocks' => $blocks->all(),
            'block' => $block,
            'cash' => [
                'opening' => $summary->openingBalance,
                'patrol_deposits' => $summary->in(CashKind::PatrolDeposit),
                'direct_deposits' => $summary->in(CashKind::DirectDeposit),
                'opening_entries' => $summary->in(CashKind::OpeningBalance),
                'loan_disbursements' => $summary->in(CashKind::LoanDisbursement),
                'other_in' => $summary->in(CashKind::Correction),
                'total_in' => $summary->totalIn,
                'expenses' => $this->usage($from, $to),
                'loan_repayments' => $summary->out(CashKind::LoanRepayment),
                'other_out' => $summary->out(CashKind::Correction),
                'total_out' => $summary->totalOut,
                'closing' => $summary->closingBalance,
                'months' => $cashMonths,
                'loans' => $this->loansAsOf($to),
            ],
            'rows' => $rows->all(),
            'totals' => [
                'months' => array_map(fn (int $index) => [
                    'contributed' => (int) $rows->sum(fn (array $row) => $row['months'][$index]['contributed'] ?? 0),
                    'closing_balance' => (int) $rows->sum(fn (array $row) => $row['months'][$index]['closing_balance'] ?? 0),
                ], array_keys(array_keys($months))),
                'contributed' => (int) $rows->sum('contributed'),
                'obligation' => (int) $rows->sum('obligation'),
                'closing_balance' => (int) $rows->sum('closing_balance'),
            ],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function liveResidentRows(string $month)
    {
        [$start, $end] = $this->range($month);
        $upTo = $this->upTo($end);

        $occupancies = Occupancy::query()
            ->whereDate('starts_on', '<=', $upTo->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start->toDateString()))
            ->with('house:id,block,number,code')
            ->get()
            ->sortBy(fn (Occupancy $occupancy) => $occupancy->house->code, SORT_NATURAL)
            ->values();
        $summaries = $this->balances->monthlySummariesUpTo($occupancies, $month, $upTo);

        return $occupancies->map(fn (Occupancy $occupancy) => [
            'house_id' => $occupancy->house_id,
            'house' => $occupancy->house->code,
            'block' => $occupancy->house->block,
            'resident' => $occupancy->resident_name,
            ...array_intersect_key($summaries[$occupancy->id]->toArray(withDays: false), array_flip([...self::RESIDENT_COLUMNS, 'status'])),
        ]);
    }

    /**
     * Baris rekap dari potret tutup buku (kode rumah → id dan blok untuk tautan dan filter).
     *
     * Blok diambil dari data rumah, bukan dari kode: kode "nomor saja" (T-68) tidak memuat blok.
     * Kode di potret yang tidak lagi dikenal (format kode diganti setelah tutup buku) jatuh ke
     * bagian sebelum strip, atau tanpa blok.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array{id: int, block: string}>  $houses
     * @return array<string, mixed>
     */
    private function residentRow(array $row, array $houses): array
    {
        $house = $houses[$row['house']] ?? null;

        return [
            'house_id' => $house['id'] ?? null,
            'house' => $row['house'],
            'block' => $house['block'] ?? (str_contains($row['house'], '-') ? explode('-', $row['house'])[0] : '-'),
            'resident' => $row['resident'],
            ...array_intersect_key($row, array_flip([...self::RESIDENT_COLUMNS, 'status'])),
        ];
    }

    /**
     * @return array<string, array{id: int, block: string}> kode rumah → id dan blok
     */
    private function housesByCode(): array
    {
        return House::query()->get(['id', 'code', 'block'])
            ->mapWithKeys(fn (House $house) => [$house->code => ['id' => $house->id, 'block' => $house->block]])
            ->all();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

        return [$start, $start->endOfMonth()->startOfDay()];
    }

    /**
     * Batas hitung suatu bulan: akhir bulan, atau hari ini bila bulannya masih berjalan.
     */
    private function upTo(CarbonImmutable $end): CarbonImmutable
    {
        $today = $this->dates->today();

        return $end->toDateString() < $today->toDateString() ? $end : $today;
    }

    private function goLiveDate(): ?CarbonImmutable
    {
        $date = $this->context->require()->go_live_date;

        return $date === null ? null : CarbonImmutable::parse($date->toDateString());
    }

    /**
     * Penggunaan dana per kategori dalam rentang tanggal (rumusnya di FundUsageService:
     * cicilan pinjaman dihitung ke kategori keperluannya, persentase berjumlah tepat 100).
     *
     * @return list<array{name: string, amount: int, percent: int}>
     */
    public function usage(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->funds->summary($from, $to);
    }

    /**
     * Rekap penggunaan dana untuk rentang bulan (PRD F-17): nominal & persentase per kategori,
     * rincian per bulan, dan catatan kebijakan yang berlaku.
     *
     * @return array<string, mixed>
     */
    public function fundUsage(string $fromMonth, string $toMonth): array
    {
        [$from] = $this->range($fromMonth);
        [, $end] = $this->range($toMonth);
        $to = $this->upTo($end);
        $usage = $this->funds->between($from, $to);
        $months = [];

        for ($month = $from; $month->format('Y-m') <= $toMonth; $month = $month->addMonth()) {
            $monthly = $this->funds->month($month->format('Y-m'));
            $months[] = [
                'month' => $month->format('Y-m'),
                'total' => $monthly['total'],
                // Nominal per kategori, mengikuti urutan kategori di rekap periode.
                'amounts' => array_map(fn (array $item) => collect($monthly['items'])->firstWhere('name', $item['name'])['amount'] ?? 0, $usage['items']),
            ];
        }

        $summary = $this->cash->summary($from, $to);

        return [
            'from' => $fromMonth,
            'to' => $toMonth,
            'through' => $to->toDateString(),
            'total' => $usage['total'],
            'items' => $usage['items'],
            'months' => $months,
            // Pembanding: pemasukan jimpitan warga pada rentang yang sama (tanpa pinjaman dan saldo awal).
            'jimpitan_income' => $summary->jimpitanIncome,
            'policy_notes' => $this->funds->policyNotes($from, $to),
        ];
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
        return ['key' => $key, 'date' => $date, 'order' => PHP_INT_MAX, 'description' => $description, 'in' => 0, 'out' => 0, 'balance' => null, 'type' => 'night', 'kind' => null];
    }
}
