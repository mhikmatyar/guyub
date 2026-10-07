<?php

namespace App\Services;

use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use App\Models\User;
use App\Services\Cash\CashDateGuard;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tutup buku bulanan (PRD F-19).
 *
 * Syarat menutup suatu bulan:
 * - bulannya sudah berakhir dan belum ditutup,
 * - berurutan: bulan-bulan sebelumnya (sejak mulai pakai) sudah ditutup,
 * - setiap malam di bulan itu sudah beres: sesi dikonfirmasi bendahara, atau dicatat "tidak ada ronda".
 *
 * Saat ditutup, angka bulan itu dipotret ke `book_closings.snapshot`. Sesudahnya transaksi baru
 * bertanggal di bulan itu ditolak (CashDateGuard); perubahan hanya lewat koreksi, yang menandai bulan itu direvisi.
 */
class BookClosingService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CashDateGuard $dates,
        private readonly CashService $cash,
        private readonly BalanceService $balances,
        private readonly LoanService $loans,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Bulan pertama yang dibukukan: bulan mulai pakai, atau bulan catatan paling awal.
     */
    public function firstMonth(): string
    {
        $goLive = $this->context->require()->go_live_date?->toDateString();

        $first = $goLive ?? collect([
            CashTransaction::query()->min('date'),
            Contribution::query()->min('date'),
            PatrolSession::query()->min('date'),
        ])->filter()->min() ?? $this->dates->today()->toDateString();

        return substr((string) $first, 0, 7);
    }

    /**
     * Bulan berikutnya yang harus ditutup (bulan tertua yang belum ditutup), atau null bila
     * semua bulan yang sudah berakhir sudah ditutup.
     */
    public function nextMonthToClose(): ?string
    {
        $last = BookClosing::query()->max('month');
        $next = $last === null ? $this->firstMonth() : CarbonImmutable::createFromFormat('!Y-m', $last)->addMonth()->format('Y-m');

        return $next < $this->dates->today()->format('Y-m') ? $next : null;
    }

    /**
     * Malam di bulan itu yang belum beres, urut tanggal.
     *
     * @return list<array{date: string, reason: string, session_id: ?int}>
     */
    public function blockers(string $month): array
    {
        [$start, $end] = $this->range($month);
        $goLive = $this->context->require()->go_live_date?->toDateString();
        $from = $goLive !== null && $goLive > $start->toDateString() ? CarbonImmutable::parse($goLive) : $start;
        $today = $this->dates->today();
        $to = $end->toDateString() < $today->toDateString() ? $end : $today;

        $sessions = PatrolSession::query()
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get()
            ->keyBy(fn (PatrolSession $session) => $session->date->toDateString());

        $blockers = [];

        for ($day = $from; $day->toDateString() <= $to->toDateString(); $day = $day->addDay()) {
            $session = $sessions->get($day->toDateString());

            $reason = match (true) {
                $session === null => 'Belum ada sesi maupun keterangan',
                $session->status === PatrolSessionStatus::Open => 'Sesi belum diserahkan petugas',
                $session->status === PatrolSessionStatus::Submitted => 'Setoran belum dicocokkan',
                default => null,
            };

            if ($reason !== null) {
                $blockers[] = ['date' => $day->toDateString(), 'reason' => $reason, 'session_id' => $session?->id];
            }
        }

        return $blockers;
    }

    /**
     * Keadaan tutup buku suatu bulan untuk ditampilkan di tab Kas.
     *
     * @return array{month: string, state: string, message: ?string, blockers: list<array<string, mixed>>, closed_at: ?string, closed_by: ?string, revised_at: ?string}
     */
    public function status(string $month): array
    {
        $closing = BookClosing::query()->where('month', $month)->with('closedBy:id,name')->first();
        $base = ['month' => $month, 'message' => null, 'blockers' => [], 'closed_at' => null, 'closed_by' => null, 'revised_at' => null];

        if ($closing !== null) {
            return [...$base, 'state' => 'closed', 'closed_at' => $closing->closed_at?->toIso8601String(), 'closed_by' => $closing->closedBy?->name, 'revised_at' => $closing->revised_at?->toIso8601String()];
        }

        if ($month >= $this->dates->today()->format('Y-m')) {
            return [...$base, 'state' => 'running', 'message' => 'Bulan ini masih berjalan. Buku bisa ditutup setelah bulannya berakhir.'];
        }

        $next = $this->nextMonthToClose();

        if ($next !== $month) {
            return [...$base, 'state' => 'waiting', 'message' => $next === null ? null : 'Tutup dulu buku bulan sebelumnya.', 'next' => $next];
        }

        $blockers = $this->blockers($month);

        return [...$base, 'state' => $blockers === [] ? 'ready' : 'blocked', 'blockers' => $blockers];
    }

    /**
     * Tutup buku bulan $month ("YYYY-MM") dan simpan potretnya.
     *
     * @throws ValidationException
     */
    public function close(string $month, User $treasurer): BookClosing
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            $this->fail('Bulan tidak dikenali.');
        }

        return DB::transaction(function () use ($month, $treasurer): BookClosing {
            // Tenant dikunci supaya dua permintaan tutup buku tidak berjalan bersamaan.
            $this->context->require()->newQuery()->whereKey($this->context->require()->getKey())->lockForUpdate()->first();

            if (BookClosing::query()->where('month', $month)->exists()) {
                $this->fail('Buku bulan itu sudah ditutup.');
            }

            if ($month >= $this->dates->today()->format('Y-m')) {
                $this->fail('Bulan itu belum berakhir. Buku bisa ditutup setelah bulannya selesai.');
            }

            if ($month < $this->firstMonth()) {
                $this->fail('Bulan itu sebelum aplikasi mulai dipakai.');
            }

            $next = $this->nextMonthToClose();

            if ($next !== $month) {
                $this->fail('Tutup buku harus berurutan. Tutup dulu buku bulan '.$this->monthLabel((string) $next).'.');
            }

            $blockers = $this->blockers($month);

            if ($blockers !== []) {
                $dates = collect($blockers)->map(fn (array $blocker) => CarbonImmutable::parse($blocker['date'])->format('d/m'))->implode(', ');

                // Rinciannya (tanggal + sebabnya) tampil di tab Kas lewat status().
                $this->fail('Masih ada '.count($blockers)." malam yang belum beres: {$dates}.");
            }

            try {
                $closing = BookClosing::query()->create([
                    'month' => $month,
                    'closed_by' => $treasurer->getKey(),
                    'closed_at' => now(),
                    'snapshot' => $this->snapshot($month),
                ]);
            } catch (UniqueConstraintViolationException) {
                $this->fail('Buku bulan itu sudah ditutup.');
            }

            $this->audit->record('book.closed', $closing, newValues: [
                'month' => $month,
                'closing_balance' => $closing->snapshot['cash']['closing_balance'],
            ], actor: $treasurer);

            return $closing;
        });
    }

    /**
     * Potret angka satu bulan: ringkasan kas, penggunaan dana, sisa pinjaman, dan ringkasan tiap penghuni.
     * Dihitung oleh service masing-masing; kelas ini hanya mengumpulkannya.
     *
     * @return array{cash: array<string, mixed>, usage: list<array<string, mixed>>, loans: list<array<string, mixed>>, occupancies: list<array<string, mixed>>}
     */
    public function snapshot(string $month): array
    {
        [$start, $end] = $this->range($month);

        $usage = CashTransaction::query()
            ->where('kind', CashKind::Expense)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->with('expenseCategory:id,name')
            ->get()
            ->groupBy(fn (CashTransaction $expense) => $expense->expenseCategory?->name ?? 'Tanpa kategori')
            ->map(fn ($group, string $name) => ['name' => $name, 'amount' => (int) $group->sum('amount')])
            ->sortByDesc('amount')
            ->values()
            ->all();

        $loans = Loan::query()->whereDate('borrowed_on', '<=', $end->toDateString())->orderBy('borrowed_on')->orderBy('id')->get();
        $outstanding = $this->loans->outstandingOf($loans, $end);

        // Penghuni yang tinggal setidaknya sehari di bulan itu.
        $occupancies = Occupancy::query()
            ->whereDate('starts_on', '<=', $end->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start->toDateString()))
            ->with('house:id,block,number,code')
            ->get()
            ->sortBy(fn (Occupancy $occupancy) => $occupancy->house->code, SORT_NATURAL)
            ->values();
        $summaries = $this->balances->monthlySummaries($occupancies, $month);

        return [
            'cash' => $this->cash->monthSummary($month)->toArray(),
            'usage' => $usage,
            'loans' => $loans
                ->map(fn (Loan $loan) => ['id' => $loan->id, 'lender' => $loan->lender_name, 'purpose' => $loan->purpose, 'principal' => $loan->principal, 'outstanding' => $outstanding[$loan->id]])
                ->filter(fn (array $loan) => $loan['outstanding'] > 0)
                ->values()
                ->all(),
            'occupancies' => $occupancies->map(fn (Occupancy $occupancy) => [
                'house' => $occupancy->house->code,
                'resident' => $occupancy->resident_name,
                ...$summaries[$occupancy->id]->toArray(withDays: false),
            ])->all(),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

        return [$start, $start->endOfMonth()->startOfDay()];
    }

    private function monthLabel(string $month): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month)->locale('id')->translatedFormat('F Y');
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['month' => $message]);
    }
}
