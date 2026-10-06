<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Models\PolicyNote;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kategori pengeluaran dan catatan kebijakan alokasi dana (F-17).
 *
 * Kategori tidak dihapus, hanya dinonaktifkan, supaya transaksi lama tetap berkategori.
 * Catatan kebijakan tidak diubah di tempat: perubahan = catatan baru, yang lama jadi riwayat.
 */
class ExpenseCategoryController extends Controller
{
    private const NAME_MAX = 60;

    public function index(TenantContext $context): Response
    {
        $today = CarbonImmutable::now($context->require()->timezone)->toDateString();

        $notes = PolicyNote::query()->orderByDesc('effective_from')->orderByDesc('id')->get();
        // Yang berlaku: catatan terbaru yang tanggal berlakunya sudah tiba.
        $current = $notes->first(fn (PolicyNote $note) => $note->effective_from->toDateString() <= $today);

        return Inertia::render('Admin/ExpenseCategories', [
            'today' => $today,
            'categories' => $this->ordered()
                ->withCount('cashTransactions')
                ->get()
                ->map(fn (ExpenseCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'is_active' => $category->is_active,
                    'is_system' => $category->name === ExpenseCategory::LOAN_REPAYMENT,
                    'transactions_count' => $category->cash_transactions_count,
                ])
                ->all(),
            'policyNotes' => $notes->map(fn (PolicyNote $note) => [
                'id' => $note->id,
                'body' => $note->body,
                'effective_from' => $note->effective_from->toDateString(),
                'status' => match (true) {
                    $note->is($current) => 'current',
                    $note->effective_from->toDateString() > $today => 'upcoming',
                    default => 'past',
                },
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = $this->validatedName($request);

        $category = ExpenseCategory::query()->create([
            'name' => $name,
            'is_active' => true,
            'sort' => ((int) ExpenseCategory::query()->max('sort')) + 1,
        ]);

        return back()->with('status', "Kategori {$category->name} ditambahkan.");
    }

    /**
     * Ubah nama dan/atau aktif-nonaktif.
     */
    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $name = $this->validatedName($request, $category);
        $active = $request->boolean('is_active', $category->is_active);

        if ($category->name === ExpenseCategory::LOAN_REPAYMENT && ($name !== $category->name || ! $active)) {
            throw ValidationException::withMessages([
                'name' => 'Kategori ini dipakai untuk cicilan pinjaman, jadi tidak bisa diganti namanya atau dinonaktifkan.',
            ]);
        }

        $wasActive = $category->is_active;
        $category->update(['name' => $name, 'is_active' => $active]);

        return back()->with('status', match (true) {
            $wasActive && ! $active => "Kategori {$category->name} dinonaktifkan. Transaksi lama tetap memakai kategori ini.",
            ! $wasActive && $active => "Kategori {$category->name} diaktifkan lagi.",
            default => "Kategori {$category->name} diperbarui.",
        });
    }

    /**
     * Simpan urutan tampil: daftar id semua kategori, dari atas ke bawah.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $ids = array_map(intval(...), $data['ids']);
        $existing = ExpenseCategory::query()->pluck('id')->all();

        if (array_diff($ids, $existing) !== [] || array_diff($existing, $ids) !== []) {
            throw ValidationException::withMessages(['ids' => 'Daftar kategori sudah berubah. Muat ulang halaman lalu coba lagi.']);
        }

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                ExpenseCategory::query()->whereKey($id)->update(['sort' => $position + 1]);
            }
        });

        return back()->with('status', 'Urutan kategori tersimpan.');
    }

    public function storePolicyNote(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], [
            'effective_from.date_format' => 'Tanggal berlaku tidak benar.',
        ], [
            'body' => 'catatan kebijakan',
            'effective_from' => 'tanggal berlaku',
        ]);

        PolicyNote::query()->create(['body' => trim($data['body']), 'effective_from' => $data['effective_from']]);

        return back()->with('status', 'Catatan kebijakan tersimpan. Catatan sebelumnya tetap ada di riwayat.');
    }

    /**
     * @return Builder<ExpenseCategory>
     */
    private function ordered()
    {
        return ExpenseCategory::query()->orderBy('sort')->orderBy('id');
    }

    private function validatedName(Request $request, ?ExpenseCategory $ignore = null): string
    {
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX,
                Rule::unique('expense_categories', 'name')
                    ->where('tenant_id', app(TenantContext::class)->require()->getKey())
                    ->ignore($ignore?->getKey()),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => 'Sudah ada kategori dengan nama itu.',
        ], [
            'name' => 'nama kategori',
        ]);

        return $data['name'];
    }
}
