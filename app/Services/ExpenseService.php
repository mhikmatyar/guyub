<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\Cash\CashDateGuard;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pengeluaran kas jimpitan (PRD F-16): satu baris `cash_transactions` keluar berjenis `expense`.
 * Setelah tercatat tidak ada jalur ubah/hapus biasa; perubahan hanya lewat koreksi (F-10).
 */
class ExpenseService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CashDateGuard $dates,
    ) {}

    /**
     * Kategori yang bisa dipilih untuk pengeluaran biasa: yang aktif, kecuali
     * "Pengembalian pinjaman" (cicilan dicatat lewat menu pinjaman, F-20).
     *
     * @return Builder<ExpenseCategory>
     */
    public function selectableCategories()
    {
        return ExpenseCategory::query()
            ->where('is_active', true)
            ->where('name', '!=', ExpenseCategory::LOAN_REPAYMENT)
            ->orderBy('sort')
            ->orderBy('id');
    }

    /**
     * @param  string  $clientUuid  dibuat sekali per form; kiriman ulang dengan UUID yang sama tidak membuat pengeluaran kedua
     *
     * @throws ValidationException
     */
    public function record(
        ExpenseCategory $category,
        int $amount,
        CarbonInterface|string $date,
        string $description,
        ?UploadedFile $receipt,
        User $treasurer,
        string $clientUuid,
    ): CashTransaction {
        $description = trim($description);

        if (! $this->selectableCategories()->whereKey($category->getKey())->exists()) {
            throw ValidationException::withMessages(['expense_category_id' => 'Kategori ini tidak bisa dipakai. Pilih kategori lain.']);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari Rp 0.']);
        }

        if ($description === '') {
            throw ValidationException::withMessages(['description' => 'Isi keterangan pengeluarannya.']);
        }

        $day = $this->dates->assertOpen($date);
        $existing = fn () => CashTransaction::query()->where('client_uuid', $clientUuid)->first();

        if (($duplicate = $existing()) !== null) {
            return $duplicate;
        }

        // Nama file acak, folder per perumahan, di disk privat: tidak bisa dibuka atau dijalankan lewat URL langsung.
        $path = $receipt?->store("tenants/{$this->context->require()->getKey()}/receipts");

        if ($receipt !== null && $path === false) {
            throw ValidationException::withMessages(['receipt' => 'Foto nota gagal disimpan. Coba lagi.']);
        }

        try {
            return CashTransaction::query()->create([
                'date' => $day->toDateString(),
                'direction' => CashDirection::Out,
                'amount' => $amount,
                'kind' => CashKind::Expense,
                'expense_category_id' => $category->getKey(),
                'description' => $description,
                'receipt_path' => $path,
                'client_uuid' => $clientUuid,
                'recorded_by' => $treasurer->getKey(),
            ]);
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::delete($path);
            }

            // Dua kiriman bersamaan dengan UUID yang sama: yang kalah cepat memakai pengeluaran yang sudah tersimpan.
            if ($exception instanceof UniqueConstraintViolationException && ($duplicate = $existing()) !== null) {
                return $duplicate;
            }

            throw $exception;
        }
    }
}
