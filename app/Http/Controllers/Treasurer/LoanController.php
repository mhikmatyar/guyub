<?php

namespace App\Http\Controllers\Treasurer;

use App\Http\Controllers\Controller;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Services\Cash\CashDateGuard;
use App\Services\LoanService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pinjaman antar kas untuk bendahara (F-20): daftar pinjaman dengan sisa utang,
 * catat pinjaman baru, dan catat cicilan.
 */
class LoanController extends Controller
{
    public const MAX_AMOUNT = 1000000000;

    public const MAX_NOTE = 150;

    public function __construct(
        private readonly LoanService $loans,
        private readonly CashDateGuard $dates,
    ) {}

    public function index(TenantContext $context): Response
    {
        $loans = Loan::query()
            ->with(['purposeCategory:id,name', 'repayments' => fn ($query) => $query->orderByDesc('date')->orderByDesc('id')])
            ->orderByRaw("status = 'paid'")
            ->orderByDesc('borrowed_on')
            ->orderByDesc('id')
            ->get();
        $outstanding = $this->loans->outstandingOf($loans);

        return Inertia::render('Treasurer/Loans/Index', [
            'loans' => $loans->map(fn (Loan $loan) => [
                'id' => $loan->id,
                'lender' => $loan->lender_name,
                'purpose' => $loan->purpose,
                'category' => $loan->purposeCategory?->name,
                'principal' => $loan->principal,
                'outstanding' => $outstanding[$loan->id],
                'borrowed_on' => $loan->borrowed_on->toDateString(),
                'disbursed_to_cash' => $loan->disbursed_to_cash,
                'status' => $loan->status->value,
                'note' => $loan->note,
                'repayments' => $loan->repayments->map(fn (CashTransaction $repayment) => [
                    'id' => $repayment->id,
                    'date' => $repayment->date->toDateString(),
                    'amount' => $repayment->amount,
                ])->all(),
            ])->all(),
            'totalOutstanding' => $outstanding->sum(),
            'today' => $this->dates->today()->toDateString(),
            'minDate' => $context->require()->go_live_date?->toDateString(),
            'maxAmount' => self::MAX_AMOUNT,
            'maxNote' => self::MAX_NOTE,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Treasurer/Loans/Create', [
            'categories' => $this->loans->purposeCategories()->get(['id', 'name'])->map(fn (ExpenseCategory $category) => ['id' => $category->id, 'name' => $category->name])->all(),
            'today' => $this->dates->today()->toDateString(),
            'maxAmount' => self::MAX_AMOUNT,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lender_name' => ['required', 'string', 'max:100'],
            'purpose' => ['required', 'string', 'max:150'],
            'purpose_category_id' => ['nullable', 'integer'],
            'principal' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'borrowed_on' => ['required', 'date_format:Y-m-d'],
            'disbursed_to_cash' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
            'client_uuid' => ['required', 'uuid'],
        ], [
            'lender_name.required' => 'Isi pemberi pinjamannya.',
            'lender_name.max' => 'Nama pemberi pinjaman paling panjang 100 huruf.',
            'purpose.required' => 'Isi keperluan pinjamannya.',
            'purpose.max' => 'Keperluan paling panjang 150 huruf.',
            'purpose_category_id.integer' => 'Kategori tidak dikenali.',
            'principal.required' => 'Isi jumlah pinjamannya.',
            'principal.integer' => 'Jumlah pinjaman harus bilangan bulat rupiah, tanpa koma atau titik.',
            'principal.min' => 'Jumlah pinjaman harus lebih dari Rp 0.',
            'principal.max' => 'Jumlah pinjaman paling besar Rp 1.000.000.000.',
            'borrowed_on.required' => 'Isi tanggal pinjamnya.',
            'borrowed_on.date_format' => 'Tanggal tidak dikenali.',
            'disbursed_to_cash.required' => 'Pilih apakah uangnya masuk kas jimpitan.',
            'disbursed_to_cash.boolean' => 'Pilih apakah uangnya masuk kas jimpitan.',
            'note.max' => 'Catatan paling panjang 500 huruf.',
            'client_uuid.required' => 'Muat ulang halaman lalu coba lagi.',
            'client_uuid.uuid' => 'Muat ulang halaman lalu coba lagi.',
        ]);

        $loan = $this->loans->record([
            'lender_name' => $data['lender_name'],
            'purpose' => $data['purpose'],
            'purpose_category_id' => isset($data['purpose_category_id']) ? (int) $data['purpose_category_id'] : null,
            'principal' => (int) $data['principal'],
            'borrowed_on' => $data['borrowed_on'],
            'disbursed_to_cash' => (bool) $data['disbursed_to_cash'],
            'note' => $data['note'] ?? null,
        ], $request->user(), $data['client_uuid']);

        return redirect(TenantUrl::route('treasurer.loans.index'))->with('status', $loan->disbursed_to_cash
            ? "Pinjaman dari {$loan->lender_name} tercatat dan masuk kas."
            : "Pinjaman dari {$loan->lender_name} tercatat sebagai utang (tidak masuk kas).");
    }

    public function repay(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
            'client_uuid' => ['required', 'uuid'],
        ], [
            'amount.required' => 'Isi nominal cicilannya.',
            'amount.integer' => 'Nominal harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amount.min' => 'Nominal cicilan harus lebih dari Rp 0.',
            'amount.max' => 'Nominal paling besar Rp 1.000.000.000.',
            'date.required' => 'Isi tanggal cicilannya.',
            'date.date_format' => 'Tanggal tidak dikenali.',
            'note.max' => 'Catatan paling panjang '.self::MAX_NOTE.' huruf.',
            'client_uuid.required' => 'Muat ulang halaman lalu coba lagi.',
            'client_uuid.uuid' => 'Muat ulang halaman lalu coba lagi.',
        ]);

        $this->loans->repay($loan, (int) $data['amount'], $data['date'], $data['note'] ?? null, $request->user(), $data['client_uuid']);

        $left = $this->loans->outstanding($loan);

        return back()->with('status', $left === 0
            ? "Pinjaman dari {$loan->lender_name} lunas."
            : 'Cicilan tercatat. Sisa pinjaman Rp '.number_format($left, 0, ',', '.').'.');
    }
}
