<?php

namespace App\Http\Controllers\Treasurer;

use App\Http\Controllers\Controller;
use App\Models\Contribution;
use App\Models\House;
use App\Models\Occupancy;
use App\Services\BalanceService;
use App\Services\Cash\CashDateGuard;
use App\Services\CorrectionService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tab Warga bendahara (F-07; mockup v2 B5): saldo dan status tiap rumah, lalu detail per rumah.
 * Semua angka saldo berasal dari BalanceService; controller ini hanya menyusun tampilannya.
 */
class ResidentController extends Controller
{
    private const STATUSES = ['arrears', 'overpaid', 'settled'];

    public function __construct(
        private readonly BalanceService $balances,
        private readonly CashDateGuard $dates,
        private readonly CorrectionService $corrections,
    ) {}

    public function index(Request $request): Response
    {
        $today = $this->dates->today();
        $houses = House::query()->get()->sortBy('code', SORT_NATURAL)->values();
        $occupancies = Occupancy::query()->activeOn($today)->get()->keyBy('house_id');
        $balances = $this->balances->balances($occupancies->values(), $today);

        $lastPaid = Contribution::query()
            ->whereIn('occupancy_id', $occupancies->pluck('id'))
            ->where('amount', '>', 0)
            ->groupBy('occupancy_id')
            ->selectRaw('occupancy_id, MAX(date) AS last_paid')
            ->toBase()
            ->pluck('last_paid', 'occupancy_id');

        // Rumah tak dihuni: sejak kapan (sehari setelah penghuni terakhir keluar).
        $vacantIds = $houses->pluck('id')->diff($occupancies->keys());
        $lastLeft = Occupancy::query()
            ->whereIn('house_id', $vacantIds)
            ->whereNotNull('ends_on')
            ->whereDate('ends_on', '<', $today->toDateString())
            ->groupBy('house_id')
            ->selectRaw('house_id, MAX(ends_on) AS left_on')
            ->toBase()
            ->pluck('left_on', 'house_id');

        $rows = $houses->map(function (House $house) use ($occupancies, $balances, $lastPaid, $lastLeft, $today): array {
            $occupancy = $occupancies->get($house->id);
            $balance = $occupancy === null ? null : $balances->get($occupancy->id);

            return [
                'id' => $house->id,
                'code' => $house->code,
                'block' => $house->block,
                'resident' => $occupancy?->resident_name,
                'balance' => $balance?->balance,
                'status' => $balance?->status->value ?? 'vacant',
                'last_paid_on' => $occupancy !== null && isset($lastPaid[$occupancy->id]) ? CarbonImmutable::parse($lastPaid[$occupancy->id])->toDateString() : null,
                'arrears_nights' => $balance === null ? 0 : $this->balances->arrearsNights($balance, $today),
                'vacant_since' => $occupancy === null && isset($lastLeft[$house->id]) ? CarbonImmutable::parse($lastLeft[$house->id])->addDay()->toDateString() : null,
            ];
        });

        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;
        $blocks = $houses->pluck('block')->unique()->sort(SORT_NATURAL)->values();
        $block = $blocks->contains($request->query('blok')) ? $request->query('blok') : null;

        // Hitungan di chip mengikuti filter blok, supaya angkanya cocok dengan daftar di bawahnya.
        $inBlock = $block === null ? $rows : $rows->where('block', $block)->values();

        return Inertia::render('Treasurer/Residents/Index', [
            'houses' => $inBlock
                // Filter status menyembunyikan rumah tak dihuni; "Semua" menaruhnya di akhir.
                ->filter(fn (array $row) => $status === null || $row['status'] === $status)
                ->sortBy(fn (array $row) => $row['status'] === 'vacant' ? 1 : 0)
                ->values()
                ->all(),
            'counts' => [
                'occupied' => $inBlock->where('status', '!=', 'vacant')->count(),
                'arrears' => $inBlock->where('status', 'arrears')->count(),
                'overpaid' => $inBlock->where('status', 'overpaid')->count(),
                'settled' => $inBlock->where('status', 'settled')->count(),
                'vacant' => $inBlock->where('status', 'vacant')->count(),
            ],
            'blocks' => $blocks->all(),
            'filters' => ['status' => $status, 'blok' => $block],
            'asOf' => $today->toDateString(),
        ]);
    }

    public function show(Request $request, House $house, TenantContext $context): Response
    {
        $today = $this->dates->today();
        $occupancies = $house->occupancies()->orderByDesc('starts_on')->get();
        $started = $occupancies->filter(fn (Occupancy $occupancy) => $occupancy->starts_on->toDateString() <= $today->toDateString());
        $current = $started->first(fn (Occupancy $occupancy) => $occupancy->isActiveOn($today));

        // Yang ditampilkan: penghuni yang dipilih dari riwayat, kalau tidak penghuni sekarang, kalau tidak yang terakhir.
        $selected = $started->firstWhere('id', (int) $request->query('penghuni')) ?? $current ?? $started->first();

        // Saldo tiap penghuni per hari ini, atau per hari terakhir tinggal bagi yang sudah keluar.
        $history = $occupancies->map(function (Occupancy $occupancy) use ($today, $current): array {
            $asOf = $occupancy->ends_on !== null && $occupancy->ends_on->toDateString() < $today->toDateString() ? $occupancy->ends_on : $today;
            $balance = $occupancy->starts_on->toDateString() <= $today->toDateString() ? $this->balances->balance($occupancy, $asOf) : null;

            return [
                'id' => $occupancy->id,
                'resident' => $occupancy->resident_name,
                'starts_on' => $occupancy->starts_on->toDateString(),
                'ends_on' => $occupancy->ends_on?->toDateString(),
                'current' => $current !== null && $occupancy->is($current),
                'balance' => $balance?->balance,
                'status' => $balance?->status->value,
            ];
        });

        return Inertia::render('Treasurer/Residents/Show', [
            'house' => ['id' => $house->id, 'code' => $house->code, 'block' => $house->block],
            'occupancy' => $selected === null ? null : $this->detail($selected, $request->query('bulan'), $today, $context, $current),
            'history' => $history->values()->all(),
            'asOf' => $today->toDateString(),
        ]);
    }

    /**
     * Saldo, statistik bulan, dan rincian harian satu penghuni.
     *
     * @return array<string, mixed>
     */
    private function detail(Occupancy $occupancy, mixed $requestedMonth, CarbonImmutable $today, TenantContext $context, ?Occupancy $current): array
    {
        $isCurrent = $current !== null && $occupancy->is($current);
        // Penghuni yang sudah keluar dilihat per hari terakhirnya tinggal.
        $asOf = $isCurrent || $occupancy->ends_on === null || $occupancy->ends_on->toDateString() > $today->toDateString()
            ? $today
            : CarbonImmutable::parse($occupancy->ends_on->toDateString());
        $balance = $this->balances->balance($occupancy, $asOf);

        // Bulan yang bisa dibuka: sejak mulai tinggal (atau mulai pakai, mana yang lebih akhir) sampai bulan $asOf.
        $goLive = $context->require()->go_live_date?->toDateString();
        $first = max($occupancy->starts_on->toDateString(), $goLive ?? $occupancy->starts_on->toDateString());
        $months = [];

        for ($month = $asOf->startOfMonth(); $month->format('Y-m') >= substr($first, 0, 7) && count($months) < 36; $month = $month->subMonth()) {
            $months[] = $month->format('Y-m');
        }

        $months = $months === [] ? [$asOf->format('Y-m')] : $months;
        $month = in_array($requestedMonth, $months, true) ? $requestedMonth : $months[0];
        // Bulan berjalan dihitung sampai $asOf: hari yang belum tiba belum punya kewajiban.
        $summary = $this->balances->monthlySummaryUpTo($occupancy, $month, $asOf)->toArray();
        $days = $summary['days'];
        unset($summary['days']);

        return [
            'id' => $occupancy->id,
            'resident' => $occupancy->resident_name,
            'phone' => $occupancy->phone,
            'starts_on' => $occupancy->starts_on->toDateString(),
            'ends_on' => $occupancy->ends_on?->toDateString(),
            'current' => $isCurrent,
            'as_of' => $asOf->toDateString(),
            'balance' => $balance->balance,
            'status' => $balance->status->value,
            'arrears_nights' => $this->balances->arrearsNights($balance, $asOf),
            'opening_balance' => $occupancy->opening_balance,
            'opening_note' => $occupancy->opening_note,
            'month' => $month,
            'months' => $months,
            'summary' => $summary,
            'days' => array_reverse($days),
            // Riwayat koreksi setoran penghuni ini (catatan ronda maupun setoran langsung).
            'corrections' => $this->corrections->history(Contribution::class, Contribution::query()->where('occupancy_id', $occupancy->id)->pluck('id')),
        ];
    }
}
