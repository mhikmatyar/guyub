<?php

namespace App\Http\Controllers\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Treasurer\StoreExpenseRequest;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\PatrolSession;
use App\Services\BookClosingService;
use App\Services\Cash\CashDateGuard;
use App\Services\CashService;
use App\Services\CorrectionService;
use App\Services\ExpenseService;
use App\Services\LoanService;
use App\Services\PatrolSessionService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tab Kas bendahara (F-16; mockup v2 B4): transaksi satu bulan, ringkasan, penggunaan dana,
 * dan pencatatan pengeluaran. Tidak ada jalur ubah/hapus: perubahan hanya lewat koreksi (F-10).
 */
class CashController extends Controller
{
    public function __construct(
        private readonly CashService $cash,
        private readonly CashDateGuard $dates,
        private readonly ExpenseService $expenses,
        private readonly BookClosingService $closings,
    ) {}

    public function index(Request $request, TenantContext $context, PatrolSessionService $sessions, LoanService $loans): Response
    {
        $today = $this->dates->today();
        $months = $this->months($context, $today);
        $month = in_array($request->query('bulan'), $months, true) ? $request->query('bulan') : $today->format('Y-m');
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $end = $start->endOfMonth()->startOfDay();
        $closing = BookClosing::query()->where('month', $month)->first();
        // Bulan tertutup yang belum pernah dikoreksi memakai angka potret saat ditutup (F-19);
        // setelah dikoreksi, angka dihitung ulang dan bulan itu berlabel "direvisi".
        $fromSnapshot = $closing !== null && ! $closing->isRevised() && isset($closing->snapshot['cash']['closing_balance']);
        $summary = $this->cash->monthSummary($month);

        $transactions = CashTransaction::query()
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->with('expenseCategory:id,name')
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $entries = $transactions->map(fn (CashTransaction $transaction) => [
            'key' => "t{$transaction->id}",
            'date' => $transaction->date->toDateString(),
            'title' => $transaction->kind === CashKind::Expense && $transaction->expenseCategory !== null
                ? "{$transaction->expenseCategory->name} · {$transaction->description}"
                : $transaction->description,
            'amount' => $transaction->direction === CashDirection::In ? $transaction->amount : -$transaction->amount,
            'receipt_url' => $transaction->receipt_path === null ? null : TenantUrl::route('treasurer.cash.receipt', ['transaction' => $transaction->id]),
            'night' => null,
            // Hanya pengeluaran biasa yang dikoreksi dari tab ini.
            'expense' => $transaction->kind === CashKind::Expense ? ['id' => $transaction->id, 'amount' => $transaction->amount] : null,
        ]);

        // Malam tanpa uang masuk ikut tampil di urutan tanggalnya: yang dicatat tidak ada ronda, dan yang terlewat tanpa keterangan.
        $noSession = PatrolSession::query()
            ->where('status', PatrolSessionStatus::NoSession)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get()
            ->map(fn (PatrolSession $night) => ['key' => "n{$night->id}", 'date' => $night->date->toDateString(), 'title' => 'Tidak ada ronda', 'amount' => null, 'receipt_url' => null, 'night' => $night->no_session_reason, 'expense' => null]);

        $missed = collect($sessions->missedNights())
            ->filter(fn (string $date) => str_starts_with($date, $month))
            ->map(fn (string $date) => ['key' => "m{$date}", 'date' => $date, 'title' => 'Tidak ada setoran', 'amount' => null, 'receipt_url' => null, 'night' => false, 'expense' => null]);

        return Inertia::render('Treasurer/Cash/Index', [
            'month' => $month,
            'months' => $months,
            'closed' => $this->dates->isClosed($month),
            // Bulan tertutup yang datanya dikoreksi sesudahnya.
            'revised' => BookClosing::query()->where('month', $month)->whereNotNull('revised_at')->exists(),
            'maxReason' => CorrectionService::MAX_REASON,
            'maxAmount' => StoreExpenseRequest::MAX_AMOUNT,
            'summary' => $fromSnapshot
                ? [
                    'opening' => $closing->snapshot['cash']['opening_balance'],
                    'in' => $closing->snapshot['cash']['total_in'],
                    'out' => $closing->snapshot['cash']['total_out'],
                    'closing' => $closing->snapshot['cash']['closing_balance'],
                ]
                : [
                    'opening' => $summary->openingBalance,
                    'in' => $summary->totalIn,
                    'out' => $summary->totalOut,
                    'closing' => $summary->closingBalance,
                ],
            'fromSnapshot' => $fromSnapshot,
            // Keadaan tutup buku bulan ini: berjalan / menunggu bulan sebelumnya / ada malam belum beres / siap / sudah ditutup.
            'closing' => $this->closings->status($month),
            'entries' => $entries->concat($noSession)->concat($missed)->sortByDesc('date', SORT_STRING)->values()->all(),
            'usage' => $this->usage($transactions),
            // Pinjaman yang belum lunas (sisa per hari ini, bukan per bulan yang dibuka).
            'loans' => $loans->activeSummary(),
        ]);
    }

    /**
     * "Tutup Buku [Bulan]" (F-19).
     */
    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'string']], ['month.required' => 'Bulan belum dipilih.']);

        $closing = $this->closings->close($data['month'], $request->user());

        return redirect(TenantUrl::route('treasurer.cash', ['bulan' => $closing->month]))->with('status', 'Buku bulan ini sudah ditutup.');
    }

    public function createExpense(TenantContext $context): Response
    {
        return Inertia::render('Treasurer/Cash/Expense', [
            'categories' => $this->expenses->selectableCategories()->get(['id', 'name'])->map(fn (ExpenseCategory $category) => ['id' => $category->id, 'name' => $category->name])->all(),
            'today' => $this->dates->today()->toDateString(),
            'minDate' => $context->require()->go_live_date?->toDateString(),
            'maxAmount' => StoreExpenseRequest::MAX_AMOUNT,
            'maxDescription' => StoreExpenseRequest::MAX_DESCRIPTION,
            'maxReceiptKb' => StoreExpenseRequest::MAX_RECEIPT_KB,
        ]);
    }

    public function storeExpense(StoreExpenseRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // Kategori perumahan lain tidak terlihat oleh query ber-scope tenant, jadi dijawab 404.
        $category = ExpenseCategory::query()->findOrFail($data['expense_category_id']);

        $expense = $this->expenses->record($category, (int) $data['amount'], $data['date'], $data['description'], $request->file('receipt'), $request->user(), $data['client_uuid']);

        return redirect(TenantUrl::route('treasurer.cash', ['bulan' => $expense->date->format('Y-m')]))
            ->with('status', sprintf('Pengeluaran Rp %s (%s) tercatat.', number_format($expense->amount, 0, ',', '.'), $category->name));
    }

    /**
     * Foto nota: hanya lewat rute ini (butuh login bendahara), tidak pernah lewat URL publik.
     */
    public function receipt(CashTransaction $transaction): StreamedResponse
    {
        abort_if($transaction->receipt_path === null || ! Storage::exists($transaction->receipt_path), 404);

        return Storage::response($transaction->receipt_path, headers: [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Bulan yang bisa dibuka: dari bulan mulai pakai (atau transaksi pertama) sampai bulan ini, terbaru dulu.
     *
     * @return list<string> "YYYY-MM"
     */
    private function months(TenantContext $context, CarbonImmutable $today): array
    {
        $first = $context->require()->go_live_date?->toDateString() ?? CashTransaction::query()->min('date') ?? $today->toDateString();
        $months = [];

        for ($month = $today->startOfMonth(); $month->format('Y-m') >= substr((string) $first, 0, 7) && count($months) < 36; $month = $month->subMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months === [] ? [$today->format('Y-m')] : $months;
    }

    /**
     * Penggunaan dana bulan itu: pengeluaran per kategori dengan persentasenya, terbesar dulu.
     * (Rekap lengkap per periode, termasuk pinjaman, ada di laporan penggunaan dana.)
     *
     * @param  Collection<int, CashTransaction>  $transactions
     * @return list<array{name: string, amount: int, percent: int}>
     */
    private function usage($transactions): array
    {
        $expenses = $transactions->where('kind', CashKind::Expense);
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
}
