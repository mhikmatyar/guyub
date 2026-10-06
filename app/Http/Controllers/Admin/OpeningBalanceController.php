<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CashKind;
use App\Http\Controllers\Controller;
use App\Models\BookClosing;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Services\OpeningBalanceService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Saldo awal saat mulai memakai Guyub (F-18) dan pinjaman yang sudah berjalan (F-20).
 * Aturan simpan/ubah ada di OpeningBalanceService.
 */
class OpeningBalanceController extends Controller
{
    /** Batas wajar nominal rupiah di form (Rp 100 miliar). */
    private const MAX_AMOUNT = 100_000_000_000;

    public function __construct(private readonly OpeningBalanceService $openings) {}

    public function edit(TenantContext $context): Response
    {
        $tenant = $context->require();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $cash = $this->openings->cashOpening();

        // Penghuni yang bisa diberi saldo awal: yang masih menghuni, ditambah yang sudah punya saldo awal.
        $occupancies = Occupancy::query()
            ->with('house:id,code')
            ->where(fn ($query) => $query
                ->whereNull('ends_on')
                ->orWhere('opening_balance', '!=', 0)
                ->orWhereNotNull('opening_note'))
            ->get()
            ->sortBy(fn (Occupancy $occupancy) => $occupancy->house->code, SORT_NATURAL)
            ->values();

        return Inertia::render('Admin/OpeningBalance', [
            'today' => $today,
            'goLiveDate' => $tenant->go_live_date?->toDateString(),
            'hasClosedMonths' => BookClosing::query()->exists(),
            'cashOpening' => $cash?->amount,
            'occupants' => $occupancies->map(fn (Occupancy $occupancy) => [
                'id' => $occupancy->id,
                'house_code' => $occupancy->house->code,
                'name' => $occupancy->resident_name,
                'opening_balance' => $occupancy->opening_balance,
                'opening_note' => $occupancy->opening_note,
            ])->all(),
            'categories' => ExpenseCategory::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (ExpenseCategory $category) => ['id' => $category->id, 'name' => $category->name])
                ->all(),
            'loans' => Loan::query()
                ->with('purposeCategory:id,name')
                ->withSum(['cashTransactions as repaid' => fn ($query) => $query->where('kind', CashKind::LoanRepayment)], 'amount')
                ->orderBy('borrowed_on')
                ->orderBy('id')
                ->get()
                ->map(fn (Loan $loan) => [
                    'id' => $loan->id,
                    'lender_name' => $loan->lender_name,
                    'purpose' => $loan->purpose,
                    'category' => $loan->purposeCategory?->name,
                    'principal' => $loan->principal,
                    'remaining' => $loan->principal - (int) $loan->repaid,
                    'borrowed_on' => $loan->borrowed_on->toDateString(),
                    'disbursed_to_cash' => $loan->disbursed_to_cash,
                    'status' => $loan->status->value,
                    'note' => $loan->note,
                ])
                ->all(),
        ]);
    }

    public function updateGoLive(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'go_live_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'go_live_date.date_format' => 'Tanggal mulai pakai tidak benar.',
        ], $this->attributes());

        $this->openings->setGoLiveDate($data['go_live_date'], $data['reason'] ?? null);

        return back()->with('status', 'Tanggal mulai pakai tersimpan.');
    }

    public function updateCash(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.integer' => 'Saldo kas awal harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amount.min' => 'Saldo kas awal tidak boleh kurang dari 0.',
        ], $this->attributes());

        $this->openings->setCashOpening((int) $data['amount'], $data['reason'] ?? null, $request->user());

        return back()->with('status', 'Saldo kas awal tersimpan.');
    }

    public function updateOccupancy(Request $request, Occupancy $occupancy): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'between:-'.self::MAX_AMOUNT.','.self::MAX_AMOUNT],
            'note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.integer' => 'Saldo awal harus bilangan bulat rupiah, tanpa koma atau titik.',
        ], $this->attributes());

        $this->openings->setOccupancyOpening($occupancy, (int) $data['amount'], $data['note'] ?? null, $data['reason'] ?? null);

        return back()->with('status', "Saldo awal {$occupancy->resident_name} tersimpan.");
    }

    public function storeLoan(Request $request, TenantContext $context): RedirectResponse
    {
        $tenant = $context->require();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $data = $request->validate([
            'lender_name' => ['required', 'string', 'max:100'],
            'purpose' => ['required', 'string', 'max:150'],
            'purpose_category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')->where('tenant_id', $tenant->getKey())],
            'principal' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'borrowed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'principal.integer' => 'Jumlah pinjaman harus bilangan bulat rupiah, tanpa koma atau titik.',
            'principal.min' => 'Jumlah pinjaman harus lebih dari 0.',
            'borrowed_on.date_format' => 'Tanggal pinjam tidak benar.',
            'borrowed_on.before_or_equal' => 'Tanggal pinjam tidak boleh sesudah hari ini.',
            'purpose_category_id.exists' => 'Kategori tidak ditemukan.',
        ], $this->attributes());

        $loan = $this->openings->recordRunningLoan([
            'lender_name' => trim($data['lender_name']),
            'purpose' => trim($data['purpose']),
            'purpose_category_id' => isset($data['purpose_category_id']) ? (int) $data['purpose_category_id'] : null,
            'principal' => (int) $data['principal'],
            'borrowed_on' => $data['borrowed_on'],
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('status', "Pinjaman ke {$loan->lender_name} tercatat sebagai utang berjalan.");
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'go_live_date' => 'tanggal mulai pakai',
            'amount' => 'nominal',
            'note' => 'keterangan',
            'reason' => 'alasan perubahan',
            'lender_name' => 'pemberi pinjaman',
            'purpose' => 'keperluan',
            'purpose_category_id' => 'kategori',
            'principal' => 'jumlah pinjaman',
            'borrowed_on' => 'tanggal pinjam',
        ];
    }
}
