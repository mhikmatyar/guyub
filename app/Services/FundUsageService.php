<?php

namespace App\Services;

use App\Enums\CashKind;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\PolicyNote;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Rekap penggunaan dana per kategori (PRD F-17, F-20). Satu-satunya tempat rumusnya:
 *
 * - Penggunaan dana dibaca dari kategori **pengeluaran**; tidak ada alokasi yang dipotong
 *   otomatis dari pemasukan.
 * - Pengembalian pinjaman dihitung ke **kategori keperluan pinjamannya** (cicilan pinjaman
 *   gapura = pembangunan fasum). Pinjaman tanpa kategori keperluan tetap tampil sebagai
 *   "Pengembalian pinjaman". Uang pinjaman yang masuk kas bukan penggunaan dana.
 * - Persentase dibulatkan dengan sisa terbesar, jadi jumlahnya selalu tepat 100%.
 */
class FundUsageService
{
    /**
     * @return array{total: int, items: list<array{name: string, amount: int, percent: int, expenses: int, loan_repayments: int}>}
     */
    public function between(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = CarbonImmutable::parse($to)->toDateString();

        $transactions = CashTransaction::query()
            ->whereIn('kind', [CashKind::Expense, CashKind::LoanRepayment])
            ->where('direction', 'out')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->with(['expenseCategory:id,name,sort', 'loan.purposeCategory:id,name,sort'])
            ->get();

        $buckets = [];

        foreach ($transactions as $transaction) {
            $isRepayment = $transaction->kind === CashKind::LoanRepayment;
            $category = $isRepayment ? $transaction->loan?->purposeCategory : $transaction->expenseCategory;
            $name = $category?->name ?? ($isRepayment ? ExpenseCategory::LOAN_REPAYMENT : 'Tanpa kategori');

            $buckets[$name] ??= ['name' => $name, 'amount' => 0, 'percent' => 0, 'expenses' => 0, 'loan_repayments' => 0, 'sort' => $category?->sort ?? PHP_INT_MAX];
            $buckets[$name]['amount'] += $transaction->amount;
            $buckets[$name][$isRepayment ? 'loan_repayments' : 'expenses'] += $transaction->amount;
        }

        // Terbesar dulu; yang sama besar mengikuti urutan kategori supaya hasilnya tetap.
        usort($buckets, fn (array $a, array $b) => [$b['amount'], $a['sort'], $a['name']] <=> [$a['amount'], $b['sort'], $b['name']]);

        $total = array_sum(array_column($buckets, 'amount'));
        $percents = self::percentages(array_column($buckets, 'amount'));

        return [
            'total' => $total,
            'items' => array_map(
                fn (array $bucket, int $percent) => ['name' => $bucket['name'], 'amount' => $bucket['amount'], 'percent' => $percent, 'expenses' => $bucket['expenses'], 'loan_repayments' => $bucket['loan_repayments']],
                $buckets,
                $percents,
            ),
        ];
    }

    /**
     * Bentuk ringkas (nama, nominal, persen) untuk kartu dan kotak "Penggunaan dana".
     *
     * @return list<array{name: string, amount: int, percent: int}>
     */
    public function summary(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        return array_map(
            fn (array $item) => ['name' => $item['name'], 'amount' => $item['amount'], 'percent' => $item['percent']],
            $this->between($from, $to)['items'],
        );
    }

    /**
     * Penggunaan dana satu bulan ("YYYY-MM").
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function month(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

        return $this->between($start, $start->endOfMonth());
    }

    /**
     * Persentase bulat tiap bagian yang jumlahnya tepat 100 (metode sisa terbesar).
     * Semua nol (atau kosong) menghasilkan nol semua: tidak ada pembagian dengan nol.
     *
     * @param  list<int>  $amounts
     * @return list<int>
     */
    public static function percentages(array $amounts): array
    {
        $total = array_sum($amounts);

        if ($total <= 0) {
            return array_fill(0, count($amounts), 0);
        }

        $floors = [];
        $remainders = [];

        foreach ($amounts as $index => $amount) {
            $floors[$index] = intdiv($amount * 100, $total);
            $remainders[$index] = ($amount * 100) % $total;
        }

        // Sisa persen dibagikan ke bagian dengan sisa pembagian terbesar (yang lebih dulu menang bila sama).
        $left = 100 - array_sum($floors);
        $order = array_keys($remainders);
        usort($order, fn (int $a, int $b) => [$remainders[$b], $a] <=> [$remainders[$a], $b]);

        foreach (array_slice($order, 0, $left) as $index) {
            $floors[$index]++;
        }

        return array_values($floors);
    }

    /**
     * Catatan kebijakan yang berlaku selama rentang tanggal: catatan yang sedang berlaku di awal
     * rentang, ditambah yang mulai berlaku di dalam rentang. Terbaru dulu.
     *
     * @return list<array{body: string, effective_from: string, current: bool}>
     */
    public function policyNotes(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = CarbonImmutable::parse($to)->toDateString();

        $atStart = PolicyNote::query()->whereDate('effective_from', '<=', $from)->orderByDesc('effective_from')->orderByDesc('id')->first();
        $during = PolicyNote::query()->whereDate('effective_from', '>', $from)->whereDate('effective_from', '<=', $to)->get();

        $notes = collect([$atStart])->filter()->concat($during)->sortByDesc(fn (PolicyNote $note) => [$note->effective_from->toDateString(), $note->id])->values();

        return $notes->map(fn (PolicyNote $note, int $index) => [
            'body' => $note->body,
            'effective_from' => $note->effective_from->toDateString(),
            // Yang paling akhir berlaku di rentang itu.
            'current' => $index === 0,
        ])->all();
    }
}
