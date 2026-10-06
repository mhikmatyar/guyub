<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kondisi awal saat perumahan mulai memakai Guyub (PRD F-18): tanggal mulai pakai,
 * saldo kas awal, saldo awal per penghuni, dan pinjaman yang masih berjalan.
 *
 * Yang pertama kali diisi cukup disimpan; setiap perubahan sesudahnya wajib
 * beralasan dan dicatat di audit_logs. Bulan yang sudah tutup buku ditandai direvisi.
 */
class OpeningBalanceService
{
    public const CASH_DESCRIPTION = 'Saldo awal kas jimpitan';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Baris pembuka buku kas (paling banyak satu per perumahan), atau null.
     */
    public function cashOpening(): ?CashTransaction
    {
        return CashTransaction::query()->where('kind', CashKind::OpeningBalance)->orderBy('id')->first();
    }

    /**
     * Tetapkan / ubah tanggal mulai pakai. Kewajiban harian dihitung sejak tanggal ini.
     *
     * @throws ValidationException
     */
    public function setGoLiveDate(string $date, ?string $reason): void
    {
        DB::transaction(function () use ($date, $reason): void {
            $tenant = $this->lockedTenant();
            $old = $tenant->go_live_date?->toDateString();

            if ($old === $date) {
                return;
            }

            if ($old !== null) {
                $this->requireReason($reason, 'reason', 'Tanggal mulai pakai sudah tersimpan. Tulis alasan perubahannya.');

                // Mengubah tanggal mulai pakai mengubah kewajiban semua penghuni di semua bulan.
                if (BookClosing::query()->exists()) {
                    $this->fail('go_live_date', 'Sudah ada bulan yang tutup buku, jadi tanggal mulai pakai tidak bisa diubah lagi.');
                }
            }

            $earliest = $this->earliestRecordDate();

            if ($earliest !== null && $date > $earliest) {
                $this->fail('go_live_date', 'Sudah ada catatan setoran atau kas tanggal '.CarbonImmutable::parse($earliest)->format('d/m/Y').'. Tanggal mulai pakai tidak boleh sesudahnya.');
            }

            $tenant->update(['go_live_date' => $date]);

            // Baris pembuka kas selalu bertanggal sama dengan tanggal mulai pakai.
            $this->cashOpening()?->update(['date' => $date]);

            $this->audit->record('tenant.go_live_date_changed', $tenant, ['go_live_date' => $old], ['go_live_date' => $date], $reason);
        });

        // Perumahan aktif di request ini ikut memakai tanggal yang baru.
        $this->context->require()->refresh();
    }

    /**
     * Tetapkan / ubah saldo kas awal. Menyimpan nilai yang sama dua kali tidak membuat baris kedua.
     *
     * @throws ValidationException
     */
    public function setCashOpening(int $amount, ?string $reason, ?User $actor = null): void
    {
        DB::transaction(function () use ($amount, $reason, $actor): void {
            // Kunci baris perumahan: dua simpan bersamaan tidak bisa membuat dua baris pembuka.
            $tenant = $this->lockedTenant();

            if ($tenant->go_live_date === null) {
                $this->fail('amount', 'Atur tanggal mulai pakai dulu.');
            }

            $date = $tenant->go_live_date->toDateString();
            $opening = $this->cashOpening();
            $old = $opening?->amount ?? 0;

            if ($old === $amount) {
                return;
            }

            if ($opening === null) {
                $opening = CashTransaction::query()->create([
                    'date' => $date,
                    'direction' => CashDirection::In,
                    'amount' => $amount,
                    'kind' => CashKind::OpeningBalance,
                    'description' => self::CASH_DESCRIPTION,
                    'recorded_by' => $actor?->getKey(),
                ]);

                $this->audit->record('opening_balance.cash_set', $opening, newValues: ['amount' => $amount, 'date' => $date]);

                return;
            }

            $this->requireReason($reason, 'reason', 'Saldo kas awal sudah tersimpan. Tulis alasan perubahannya.');

            if ($amount === 0) {
                // Nominal kas harus > 0, jadi saldo awal 0 berarti baris pembukanya dihapus. Jejaknya dicatat atas nama perumahan.
                $opening->delete();
                $this->audit->record('opening_balance.cash_changed', $tenant, ['amount' => $old], ['amount' => 0], $reason);
            } else {
                $opening->update(['amount' => $amount]);
                $this->audit->record('opening_balance.cash_changed', $opening, ['amount' => $old], ['amount' => $amount], $reason);
            }

            $this->markClosingsRevised(substr($date, 0, 7));
        });
    }

    /**
     * Saldo awal seorang penghuni: positif = titip/deposit, negatif = disepakati menunggak.
     * Tidak mengubah saldo kas (uangnya sudah termasuk saldo kas awal).
     *
     * @throws ValidationException
     */
    public function setOccupancyOpening(Occupancy $occupancy, int $amount, ?string $note, ?string $reason): void
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);

        if ($amount !== 0 && $note === null) {
            $this->fail('note', 'Keterangan wajib diisi bila saldo awal bukan 0.');
        }

        // Saldo awal 0 berarti "mulai bersih": tidak ada yang perlu diterangkan.
        if ($amount === 0) {
            $note = null;
        }

        DB::transaction(function () use ($occupancy, $amount, $note, $reason): void {
            $occupancy = Occupancy::query()->lockForUpdate()->findOrFail($occupancy->getKey());
            $old = ['opening_balance' => $occupancy->opening_balance, 'opening_note' => $occupancy->opening_note];
            $new = ['opening_balance' => $amount, 'opening_note' => $note];

            if ($old === $new) {
                return;
            }

            $alreadySet = $old['opening_balance'] !== 0 || $old['opening_note'] !== null;

            if ($alreadySet) {
                $this->requireReason($reason, 'reason', 'Saldo awal penghuni ini sudah tersimpan. Tulis alasan perubahannya.');
            }

            $occupancy->update($new);

            $this->audit->record('opening_balance.occupancy_changed', $occupancy, $old, $new, $alreadySet ? $reason : null);
            $this->markClosingsRevised($occupancy->starts_on->format('Y-m'));
        });
    }

    /**
     * Pinjaman yang sudah berjalan sebelum mulai pakai: dicatat sebagai utang saja, tanpa uang masuk kas.
     *
     * @param  array{lender_name: string, purpose: string, purpose_category_id: ?int, principal: int, borrowed_on: string, note: ?string}  $data
     *
     * @throws ValidationException
     */
    public function recordRunningLoan(array $data): Loan
    {
        return DB::transaction(function () use ($data): Loan {
            $this->lockedTenant();

            // Pengaman klik ganda: pinjaman yang persis sama tidak dicatat dua kali.
            $duplicate = Loan::query()
                ->where('lender_name', $data['lender_name'])
                ->where('purpose', $data['purpose'])
                ->where('principal', $data['principal'])
                ->whereDate('borrowed_on', $data['borrowed_on'])
                ->exists();

            if ($duplicate) {
                $this->fail('lender_name', 'Pinjaman yang sama persis sudah tercatat.');
            }

            $loan = Loan::query()->create([...$data, 'disbursed_to_cash' => false]);

            $this->audit->record('loan.recorded', $loan, newValues: [
                'lender_name' => $loan->lender_name,
                'purpose' => $loan->purpose,
                'principal' => $loan->principal,
                'borrowed_on' => $loan->borrowed_on->toDateString(),
                'disbursed_to_cash' => false,
            ]);

            return $loan;
        });
    }

    /**
     * Tanggal catatan uang paling awal (setoran, sesi ronda, atau kas selain baris pembuka), atau null.
     */
    public function earliestRecordDate(): ?string
    {
        $dates = array_filter([
            Contribution::query()->min('date'),
            PatrolSession::query()->min('date'),
            CashTransaction::query()->where('kind', '!=', CashKind::OpeningBalance)->min('date'),
        ]);

        return $dates === [] ? null : substr((string) min($dates), 0, 10);
    }

    /**
     * Bulan yang sudah tutup buku dan ikut terpengaruh ditandai "direvisi".
     */
    private function markClosingsRevised(string $fromMonth): void
    {
        BookClosing::query()->where('month', '>=', $fromMonth)->update(['revised_at' => now()]);
    }

    private function lockedTenant(): Tenant
    {
        return Tenant::query()->lockForUpdate()->findOrFail($this->context->require()->getKey());
    }

    /**
     * @throws ValidationException
     */
    private function requireReason(?string $reason, string $field, string $message): void
    {
        if ($reason === null || trim($reason) === '') {
            $this->fail($field, $message);
        }
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
