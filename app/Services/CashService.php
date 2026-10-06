<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Models\CashTransaction;
use App\Services\Cash\CashLedger;
use App\Services\Cash\CashLedgerEntry;
use App\Services\Cash\CashSummary;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Perhitungan kas jimpitan (PRD F-16, F-20; ARCHITECTURE §2.3 cash_transactions).
 *
 *   saldo kas = Σ masuk − Σ keluar, termasuk baris saldo awal
 *
 * Kelas ini hanya membaca; pencatatan transaksi dilakukan oleh alur fiturnya
 * masing-masing. Tidak menyimpan state (aman untuk Octane).
 */
class CashService
{
    /**
     * Saldo kas di akhir hari $asOf.
     */
    public function balanceAsOf(CarbonInterface|string $asOf): int
    {
        return (int) CashTransaction::query()
            ->whereDate('date', '<=', $this->day($asOf)->toDateString())
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS balance")
            ->toBase()
            ->value('balance');
    }

    /**
     * Buku kas dari $from s.d. $to dengan saldo berjalan.
     * Urutan baris: tanggal, lalu waktu catat, lalu id.
     */
    public function ledger(CarbonInterface|string $from, CarbonInterface|string $to): CashLedger
    {
        $from = $this->day($from);
        $to = $this->day($to);
        $opening = $this->balanceAsOf($from->subDay());
        $running = $opening;
        $entries = [];

        $transactions = CashTransaction::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($transactions as $transaction) {
            $running += $transaction->direction === CashDirection::In ? $transaction->amount : -$transaction->amount;
            $entries[] = CashLedgerEntry::fromTransaction($transaction, $running);
        }

        return new CashLedger($from, $to, $opening, $entries);
    }

    /**
     * Buku kas satu bulan ("YYYY-MM"). Saldo awal bulan = saldo akhir bulan sebelumnya.
     */
    public function monthLedger(string $month): CashLedger
    {
        [$start, $end] = $this->monthRange($month);

        return $this->ledger($start, $end);
    }

    /**
     * Ringkasan per jenis transaksi untuk rentang tanggal.
     */
    public function summary(CarbonInterface|string $from, CarbonInterface|string $to): CashSummary
    {
        $from = $this->day($from);
        $to = $this->day($to);
        $inByKind = [];
        $outByKind = [];

        CashTransaction::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->groupBy('kind', 'direction')
            ->selectRaw('kind, direction, SUM(amount) AS total')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$inByKind, &$outByKind): void {
                if ($row->direction === CashDirection::In->value) {
                    $inByKind[$row->kind] = (int) $row->total;
                } else {
                    $outByKind[$row->kind] = (int) $row->total;
                }
            });

        return new CashSummary($from, $to, $this->balanceAsOf($from->subDay()), $inByKind, $outByKind);
    }

    public function monthSummary(string $month): CashSummary
    {
        [$start, $end] = $this->monthRange($month);

        return $this->summary($start, $end);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function monthRange(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

        return [$start, $start->endOfMonth()->startOfDay()];
    }

    private function day(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
