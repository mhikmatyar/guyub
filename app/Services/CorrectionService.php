<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\ContributionSource;
use App\Enums\PatrolSessionStatus;
use App\Models\AuditLog;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\PatrolSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Koreksi data yang sudah terkunci (PRD F-10). Satu-satunya jalur mengubah nominal setelah
 * laporan diserahkan / transaksi dicatat. Setiap koreksi:
 * - wajib beralasan,
 * - mengubah nilai di tempatnya dan mencatat siapa, kapan, nilai lama, nilai baru, alasan di `audit_logs`,
 * - menandai tutup buku bulan itu (dan bulan-bulan sesudahnya) sebagai direvisi.
 */
class CorrectionService
{
    public const MAX_REASON = 255;

    public const CONTRIBUTION = 'contribution.corrected';

    public const DIRECT_DEPOSIT = 'direct_deposit.corrected';

    public const EXPENSE = 'expense.corrected';

    public const RECEIVED = 'patrol_session.received_corrected';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Koreksi nominal satu setoran: catatan per rumah dari sesi ronda, atau setoran langsung.
     *
     * - Catatan ronda: boleh 0 (wadah kosong). Total catatan dan selisih sesinya dihitung ulang;
     *   kas tidak berubah, karena uang yang diterima bendahara tetap sama.
     * - Setoran langsung: minimal Rp 1, dan baris kasnya ikut berubah supaya saldo penghuni dan kas tetap cocok.
     *
     * @throws ValidationException
     */
    public function correctContribution(Contribution $contribution, int $amount, ?string $reason, User $treasurer): Contribution
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($contribution, $amount, $reason, $treasurer): Contribution {
            $contribution = Contribution::query()->lockForUpdate()->findOrFail($contribution->getKey());
            $old = $contribution->amount;
            $isDirect = $contribution->source === ContributionSource::Direct;

            if ($amount < ($isDirect ? 1 : 0)) {
                $this->fail('amount', $isDirect ? 'Nominal setoran langsung harus lebih dari Rp 0.' : 'Nominal tidak boleh kurang dari Rp 0.');
            }

            $this->assertChanged($old, $amount);

            $session = null;

            if ($contribution->patrol_session_id !== null) {
                $session = PatrolSession::query()->lockForUpdate()->findOrFail($contribution->patrol_session_id);

                if (! in_array($session->status, [PatrolSessionStatus::Submitted, PatrolSessionStatus::Confirmed], true)) {
                    $this->fail('amount', 'Sesi ini belum diserahkan; petugas masih bisa mengubah catatannya sendiri.');
                }
            }

            $contribution->update(['amount' => $amount]);

            $old = ['amount' => $old];
            $new = ['amount' => $amount];

            if ($session !== null) {
                $recorded = (int) Contribution::query()->where('patrol_session_id', $session->getKey())->sum('amount');
                $old += ['recorded_total' => $session->recorded_total, 'difference' => $session->difference];
                $session->update([
                    'recorded_total' => $recorded,
                    'difference' => $session->received_amount === null ? null : $session->received_amount - $recorded,
                ]);
                $new += ['recorded_total' => $session->recorded_total, 'difference' => $session->difference];
            }

            if ($isDirect) {
                CashTransaction::query()
                    ->where('kind', CashKind::DirectDeposit)
                    ->where('contribution_id', $contribution->getKey())
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (CashTransaction $cash) => $cash->update(['amount' => $amount]));
            }

            $this->audit->record($isDirect ? self::DIRECT_DEPOSIT : self::CONTRIBUTION, $contribution, $old + $this->context($contribution), $new, $reason, $treasurer);
            $this->markRevised($contribution->date);

            return $contribution;
        });
    }

    /**
     * Koreksi nominal pengeluaran. Saldo kas menyesuaikan.
     *
     * @throws ValidationException
     */
    public function correctExpense(CashTransaction $expense, int $amount, ?string $reason, User $treasurer): CashTransaction
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($expense, $amount, $reason, $treasurer): CashTransaction {
            $expense = CashTransaction::query()->lockForUpdate()->findOrFail($expense->getKey());

            if ($expense->kind !== CashKind::Expense) {
                $this->fail('amount', 'Hanya pengeluaran yang bisa dikoreksi di sini.');
            }

            if ($amount < 1) {
                $this->fail('amount', 'Nominal pengeluaran harus lebih dari Rp 0.');
            }

            $old = $expense->amount;
            $this->assertChanged($old, $amount);
            $expense->update(['amount' => $amount]);

            $this->audit->record(self::EXPENSE, $expense, ['amount' => $old, 'date' => $expense->date->toDateString(), 'description' => $expense->description], ['amount' => $amount], $reason, $treasurer);
            $this->markRevised($expense->date);

            return $expense;
        });
    }

    /**
     * Koreksi uang fisik yang diterima untuk sesi yang sudah dikunci (salah ketik saat mencocokkan).
     * Baris kas sesi itu ikut berubah; selisih dihitung ulang. Uang 0 = tanpa baris kas.
     *
     * @throws ValidationException
     */
    public function correctReceived(PatrolSession $session, int $amount, ?string $reason, User $treasurer): PatrolSession
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($session, $amount, $reason, $treasurer): PatrolSession {
            $session = PatrolSession::query()->lockForUpdate()->findOrFail($session->getKey());

            if ($session->status !== PatrolSessionStatus::Confirmed) {
                $this->fail('amount', 'Sesi ini belum dikonfirmasi; cocokkan dulu uangnya di halaman Setoran.');
            }

            if ($amount < 0) {
                $this->fail('amount', 'Jumlah uang tidak boleh kurang dari Rp 0.');
            }

            $old = (int) $session->received_amount;
            $this->assertChanged($old, $amount);

            $cash = $session->cash_transaction_id === null ? null : CashTransaction::query()->lockForUpdate()->find($session->cash_transaction_id);
            $oldValues = ['received_amount' => $old, 'difference' => $session->difference, 'date' => $session->date->toDateString()];

            if ($amount === 0) {
                // Nominal kas wajib > 0: sesi tanpa uang tidak punya baris kas.
                $session->update(['cash_transaction_id' => null]);
                $cash?->delete();
                $cash = null;
            } elseif ($cash === null) {
                $cash = CashTransaction::query()->create([
                    'date' => $session->date->toDateString(),
                    'direction' => CashDirection::In,
                    'amount' => $amount,
                    'kind' => CashKind::PatrolDeposit,
                    'patrol_session_id' => $session->getKey(),
                    'description' => 'Jimpitan '.($session->group?->display_name ?? 'ronda'),
                    'recorded_by' => $treasurer->getKey(),
                ]);
            } else {
                $cash->update(['amount' => $amount]);
            }

            $session->update([
                'received_amount' => $amount,
                'difference' => $amount - $session->recorded_total,
                'cash_transaction_id' => $cash?->getKey(),
            ]);

            $this->audit->record(self::RECEIVED, $session, $oldValues, ['received_amount' => $amount, 'difference' => $session->difference], $reason, $treasurer);
            $this->markRevised($session->date);

            return $session;
        });
    }

    /**
     * Riwayat koreksi untuk sekumpulan subjek sejenis, terbaru dulu.
     *
     * @param  class-string  $subjectType
     * @param  iterable<int>  $subjectIds
     * @return list<array{id: int, action: string, at: string, by: ?string, old: ?array<string, mixed>, new: ?array<string, mixed>, reason: ?string}>
     */
    public function history(string $subjectType, iterable $subjectIds, int $limit = 50): array
    {
        return AuditLog::query()
            ->whereIn('action', [self::CONTRIBUTION, self::DIRECT_DEPOSIT, self::EXPENSE, self::RECEIVED])
            ->where('subject_type', (new $subjectType)->getMorphClass())
            ->whereIn('subject_id', collect($subjectIds)->all())
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'at' => $log->created_at->toIso8601String(),
                'by' => $log->actor?->name,
                'old' => $log->old_values,
                'new' => $log->new_values,
                'reason' => $log->reason,
            ])
            ->all();
    }

    /**
     * Keterangan yang ikut disimpan di jejak audit supaya bisa dibaca tanpa membuka data aslinya.
     *
     * @return array{date: string, house: ?string}
     */
    private function context(Contribution $contribution): array
    {
        return ['date' => $contribution->date->toDateString(), 'house' => $contribution->house?->code];
    }

    /**
     * Tutup buku bulan itu dan sesudahnya ditandai direvisi (saldo bulan-bulan berikutnya ikut bergeser).
     */
    private function markRevised(CarbonInterface $date): void
    {
        BookClosing::query()->where('month', '>=', $date->format('Y-m'))->update(['revised_at' => now()]);
    }

    private function requireReason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            $this->fail('reason', 'Isi alasan koreksinya.');
        }

        return $reason;
    }

    private function assertChanged(int $old, int $new): void
    {
        if ($old === $new) {
            $this->fail('amount', 'Nominalnya sama dengan yang sekarang, jadi tidak ada yang dikoreksi.');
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
