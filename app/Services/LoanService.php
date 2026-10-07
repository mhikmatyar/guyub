<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\LoanStatus;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\Loan;
use App\Models\User;
use App\Services\Cash\CashDateGuard;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pinjaman kas jimpitan dari kas lain (PRD F-20).
 *
 *   sisa utang = pokok pinjaman − Σ cicilan (cash_transactions jenis loan_repayment)
 *
 * - Uang pinjaman yang masuk kas jimpitan dicatat sebagai kas masuk `loan_disbursement`;
 *   yang dibayarkan langsung oleh kas lain hanya menjadi utang, tanpa menyentuh saldo kas.
 * - Cicilan = kas keluar `loan_repayment` berkategori "Pengembalian pinjaman", terhubung ke pinjamannya.
 * Tidak menyimpan state (aman untuk Octane).
 */
class LoanService
{
    public function __construct(private readonly CashDateGuard $dates) {}

    /**
     * Sisa utang tiap pinjaman, dengan jumlah query tetap.
     *
     * @param  iterable<Loan>  $loans
     * @param  CarbonInterface|string|null  $asOf  hanya cicilan sampai tanggal ini yang dihitung (bawaan: semua)
     * @return Collection<int, int> sisa per id pinjaman
     */
    public function outstandingOf(iterable $loans, CarbonInterface|string|null $asOf = null): Collection
    {
        $loans = Collection::make($loans);

        $repaid = CashTransaction::query()
            ->where('kind', CashKind::LoanRepayment)
            ->when($asOf !== null, fn ($query) => $query->whereDate('date', '<=', CarbonImmutable::parse($asOf)->toDateString()))
            ->whereIn('loan_id', $loans->map->getKey()->all())
            ->groupBy('loan_id')
            ->selectRaw('loan_id, SUM(amount) AS total')
            ->toBase()
            ->pluck('total', 'loan_id');

        return $loans->mapWithKeys(fn (Loan $loan) => [$loan->getKey() => max(0, $loan->principal - (int) ($repaid[$loan->getKey()] ?? 0))]);
    }

    public function outstanding(Loan $loan): int
    {
        return $this->outstandingOf([$loan])->first();
    }

    /**
     * Pinjaman yang belum lunas beserta sisanya, terlama dulu. Dipakai beranda, tab Kas, dan laporan.
     *
     * @return list<array{id: int, lender: string, purpose: string, principal: int, outstanding: int}>
     */
    public function activeSummary(): array
    {
        $loans = Loan::query()->where('status', LoanStatus::Active)->orderBy('borrowed_on')->orderBy('id')->get();
        $outstanding = $this->outstandingOf($loans);

        return $loans->map(fn (Loan $loan) => [
            'id' => $loan->id,
            'lender' => $loan->lender_name,
            'purpose' => $loan->purpose,
            'principal' => $loan->principal,
            'outstanding' => $outstanding[$loan->id],
        ])->all();
    }

    /**
     * Kategori keperluan yang bisa dipilih (untuk rekap penggunaan dana): kategori aktif selain "Pengembalian pinjaman".
     *
     * @return Builder<ExpenseCategory>
     */
    public function purposeCategories()
    {
        return ExpenseCategory::query()
            ->where('is_active', true)
            ->where('name', '!=', ExpenseCategory::LOAN_REPAYMENT)
            ->orderBy('sort')
            ->orderBy('id');
    }

    /**
     * Catat pinjaman baru.
     *
     * @param  array{lender_name: string, purpose: string, purpose_category_id: ?int, principal: int, borrowed_on: string, disbursed_to_cash: bool, note: ?string}  $data
     * @param  string  $clientUuid  dibuat sekali per form; kiriman ulang dengan UUID yang sama tidak membuat pinjaman kedua
     *
     * @throws ValidationException
     */
    public function record(array $data, User $treasurer, string $clientUuid): Loan
    {
        $lender = trim($data['lender_name']);
        $purpose = trim($data['purpose']);
        $principal = (int) $data['principal'];
        $disbursed = (bool) $data['disbursed_to_cash'];

        if ($lender === '') {
            throw ValidationException::withMessages(['lender_name' => 'Isi pemberi pinjamannya.']);
        }

        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'Isi keperluan pinjamannya.']);
        }

        if ($principal <= 0) {
            throw ValidationException::withMessages(['principal' => 'Jumlah pinjaman harus lebih dari Rp 0.']);
        }

        if ($data['purpose_category_id'] !== null && ! $this->purposeCategories()->whereKey($data['purpose_category_id'])->exists()) {
            throw ValidationException::withMessages(['purpose_category_id' => 'Kategori ini tidak bisa dipakai. Pilih kategori lain.']);
        }

        // Uang yang masuk kas mengikuti aturan tanggal buku kas. Utang yang tidak menyentuh kas
        // boleh bertanggal lampau (termasuk bulan yang sudah ditutup), asal tidak di masa depan.
        $day = $disbursed
            ? $this->dates->assertOpen($data['borrowed_on'], 'borrowed_on')
            : CarbonImmutable::parse($data['borrowed_on'])->startOfDay();

        if ($day->toDateString() > $this->dates->today()->toDateString()) {
            throw ValidationException::withMessages(['borrowed_on' => 'Tanggal itu belum tiba.']);
        }

        $existing = fn () => Loan::query()->where('client_uuid', $clientUuid)->first();

        try {
            return DB::transaction(function () use ($existing, $data, $lender, $purpose, $principal, $disbursed, $day, $treasurer, $clientUuid): Loan {
                if (($duplicate = $existing()) !== null) {
                    return $duplicate;
                }

                $loan = Loan::query()->create([
                    'lender_name' => $lender,
                    'purpose' => $purpose,
                    'purpose_category_id' => $data['purpose_category_id'],
                    'principal' => $principal,
                    'borrowed_on' => $day->toDateString(),
                    'disbursed_to_cash' => $disbursed,
                    'status' => LoanStatus::Active,
                    'note' => trim((string) $data['note']) === '' ? null : trim((string) $data['note']),
                    'client_uuid' => $clientUuid,
                ]);

                if ($disbursed) {
                    CashTransaction::query()->create([
                        'date' => $day->toDateString(),
                        'direction' => CashDirection::In,
                        'amount' => $principal,
                        'kind' => CashKind::LoanDisbursement,
                        'loan_id' => $loan->getKey(),
                        'description' => "Pinjaman dari {$lender} · {$purpose}",
                        'recorded_by' => $treasurer->getKey(),
                    ]);
                }

                return $loan;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan dengan UUID yang sama: yang kalah cepat memakai pinjaman yang sudah tersimpan.
            return $existing() ?? throw ValidationException::withMessages(['principal' => 'Pinjaman gagal disimpan. Coba lagi.']);
        }
    }

    /**
     * Catat cicilan / pelunasan. Tidak boleh melebihi sisa utang; sisa 0 menjadikan pinjaman lunas.
     *
     * @param  string  $clientUuid  dibuat sekali per form; kiriman ulang dengan UUID yang sama tidak membuat cicilan kedua
     *
     * @throws ValidationException
     */
    public function repay(Loan $loan, int $amount, CarbonInterface|string $date, ?string $note, User $treasurer, string $clientUuid): CashTransaction
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal cicilan harus lebih dari Rp 0.']);
        }

        $day = $this->dates->assertOpen($date);
        $existing = fn () => CashTransaction::query()->where('client_uuid', $clientUuid)->first();

        try {
            return DB::transaction(function () use ($existing, $loan, $amount, $day, $note, $treasurer, $clientUuid): CashTransaction {
                if (($duplicate = $existing()) !== null) {
                    return $duplicate;
                }

                // Baris pinjaman dikunci: dua cicilan bersamaan tidak bisa sama-sama lolos melebihi sisa.
                $loan = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());
                $outstanding = $this->outstanding($loan);

                if ($loan->status === LoanStatus::Paid || $outstanding === 0) {
                    throw ValidationException::withMessages(['amount' => 'Pinjaman ini sudah lunas.']);
                }

                if ($day->toDateString() < $loan->borrowed_on->toDateString()) {
                    throw ValidationException::withMessages(['date' => 'Tanggal cicilan tidak boleh sebelum tanggal pinjam.']);
                }

                if ($amount > $outstanding) {
                    throw ValidationException::withMessages(['amount' => 'Cicilan melebihi sisa pinjaman (Rp '.number_format($outstanding, 0, ',', '.').').']);
                }

                $note = trim((string) $note);
                // Kategori bawaan; dibuat bila perumahan ini belum punya.
                $category = ExpenseCategory::query()->firstOrCreate(['name' => ExpenseCategory::LOAN_REPAYMENT], ['is_active' => true, 'sort' => 99]);

                $repayment = CashTransaction::query()->create([
                    'date' => $day->toDateString(),
                    'direction' => CashDirection::Out,
                    'amount' => $amount,
                    'kind' => CashKind::LoanRepayment,
                    'expense_category_id' => $category->getKey(),
                    'loan_id' => $loan->getKey(),
                    'description' => "Cicilan pinjaman {$loan->lender_name} · {$loan->purpose}".($note === '' ? '' : " · {$note}"),
                    'client_uuid' => $clientUuid,
                    'recorded_by' => $treasurer->getKey(),
                ]);

                if ($amount === $outstanding) {
                    $loan->update(['status' => LoanStatus::Paid]);
                }

                return $repayment;
            });
        } catch (UniqueConstraintViolationException) {
            return $existing() ?? throw ValidationException::withMessages(['amount' => 'Cicilan gagal disimpan. Coba lagi.']);
        }
    }
}
