<?php

namespace App\Http\Controllers\Treasurer;

use App\Enums\ContributionSource;
use App\Enums\PatrolSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Treasurer\ConfirmSessionRequest;
use App\Models\Contribution;
use App\Models\PatrolSession;
use App\Services\AuditLogger;
use App\Services\CorrectionService;
use App\Services\PatrolNightOverview;
use App\Services\PatrolSessionService;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setoran sesi ronda untuk bendahara (F-05; FLOWS: /bendahara/setoran):
 * daftar sesi yang menunggu dicocokkan, lalu layar "Cocokkan setoran" per sesi.
 */
class DepositController extends Controller
{
    /** Berapa sesi terkunci terakhir yang ditampilkan di daftar. */
    private const RECENT_CONFIRMED = 14;

    private const RECENT_DIRECT = 20;

    public function __construct(private readonly PatrolSessionService $sessions) {}

    public function index(PatrolNightOverview $nights): Response
    {
        $waiting = $this->query()->where('status', PatrolSessionStatus::Submitted)->orderBy('date')->get();
        $open = $this->query()->where('status', PatrolSessionStatus::Open)->orderByDesc('date')->get();
        $confirmed = $this->query()->where('status', PatrolSessionStatus::Confirmed)->orderByDesc('date')->limit(self::RECENT_CONFIRMED)->get();

        return Inertia::render('Treasurer/Deposits/Index', [
            'waiting' => $waiting->map($this->summary(...))->all(),
            'open' => $open->map($this->summary(...))->all(),
            'confirmed' => $confirmed->map($this->summary(...))->all(),
            'nights' => $nights->props(),
            'direct' => Contribution::query()
                ->where('source', ContributionSource::Direct)
                ->with(['house:id,block,number,code', 'occupancy:id,resident_name'])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->limit(self::RECENT_DIRECT)
                ->get()
                ->map(fn (Contribution $deposit) => [
                    'id' => $deposit->id,
                    'date' => $deposit->date->toDateString(),
                    'house' => $deposit->house->code,
                    'resident' => $deposit->occupancy->resident_name,
                    'amount' => $deposit->amount,
                    'note' => $deposit->note,
                ])
                ->all(),
        ]);
    }

    public function show(PatrolSession $session, CorrectionService $corrections): Response
    {
        // Malam "tidak ada sesi" tidak punya setoran untuk dicocokkan.
        abort_if($session->status === PatrolSessionStatus::NoSession, 404);

        $contributions = Contribution::query()
            ->where('patrol_session_id', $session->getKey())
            ->with(['house:id,block,number,code', 'occupancy:id,resident_name'])
            ->get();

        $session->load(['group', 'confirmedBy:id,name', 'attendees' => fn ($query) => $query->orderBy('name')])
            ->loadCount('contributions as houses_checked')
            ->loadSum('contributions as contributions_total', 'amount');

        return Inertia::render('Treasurer/Deposits/Show', [
            'session' => [
                ...$this->summary($session),
                'houses' => $session->houses_checked + $this->sessions->uncheckedCount($session),
                'difference_note' => $session->difference_note,
                'confirmed_at' => $session->confirmed_at?->toIso8601String(),
                'confirmed_by' => $session->confirmedBy?->name,
            ],
            'maxAmount' => ConfirmSessionRequest::MAX_AMOUNT,
            // Catatan per rumah malam itu, per blok. Bisa dikoreksi setelah laporan diserahkan.
            'blocks' => $contributions
                ->sortBy(fn (Contribution $contribution) => $contribution->house->code, SORT_NATURAL)
                ->groupBy(fn (Contribution $contribution) => $contribution->house->block)
                ->map(fn ($rows, string $block) => [
                    'block' => $block,
                    'houses' => $rows->map(fn (Contribution $contribution) => [
                        'id' => $contribution->id,
                        'code' => $contribution->house->code,
                        'resident' => $contribution->occupancy->resident_name,
                        'amount' => $contribution->amount,
                    ])->values()->all(),
                ])
                ->values()
                ->all(),
            'corrections' => [
                ...$corrections->history(PatrolSession::class, [$session->id]),
                ...$corrections->history(Contribution::class, $contributions->pluck('id')),
            ],
            'maxReason' => CorrectionService::MAX_REASON,
        ]);
    }

    /**
     * Bendahara menyerahkan sesi yang belum diserahkan petugas, atas nama kelompok (T-71, PRD F-05).
     * Syaratnya sama dengan petugas: daftar hadir terisi dan semua rumah aktif sudah dicek.
     */
    public function submitOnBehalf(PatrolSession $session, AuditLogger $audit): RedirectResponse
    {
        abort_if($session->status === PatrolSessionStatus::NoSession, 404);

        $wasOpen = $session->status === PatrolSessionStatus::Open;

        try {
            $submitted = $this->sessions->submit($session);
        } catch (ValidationException $exception) {
            return back()->withErrors(['session' => collect($exception->errors())->flatten()->first()]);
        }

        if ($wasOpen) {
            $audit->record(
                'patrol_session.submitted_by_treasurer',
                $submitted,
                ['status' => PatrolSessionStatus::Open->value],
                ['status' => $submitted->status->value, 'recorded_total' => $submitted->recorded_total],
            );
        }

        return redirect(TenantUrl::route('treasurer.deposits.show', ['session' => $session->getKey()]))
            ->with('status', 'Sesi diserahkan atas nama kelompok. Silakan cocokkan uang yang diterima.');
    }

    public function confirm(ConfirmSessionRequest $request, PatrolSession $session): RedirectResponse
    {
        $this->sessions->confirm(
            $session,
            (int) $request->validated('received_amount'),
            $request->validated('difference_note'),
            $request->user(),
        );

        return redirect(TenantUrl::route('treasurer.deposits.show', ['session' => $session->getKey()]))
            ->with('status', 'Setoran dikonfirmasi dan sesi dikunci.');
    }

    /**
     * @return Builder<PatrolSession>
     */
    private function query(): Builder
    {
        return PatrolSession::query()
            ->with(['group', 'attendees' => fn ($query) => $query->orderBy('name')])
            ->withCount('contributions as houses_checked')
            ->withSum('contributions as contributions_total', 'amount');
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(PatrolSession $session): array
    {
        return [
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'status' => $session->status->value,
            'group' => $session->group?->display_name ?? 'Sesi pengganti',
            // Sebelum dikunci, total mengikuti catatan petugas saat ini.
            'recorded_total' => $session->isLocked() ? $session->recorded_total : (int) $session->contributions_total,
            'houses_checked' => $session->houses_checked,
            'attendees' => $session->attendees->pluck('name')->all(),
            'received_amount' => $session->received_amount,
            'difference' => $session->difference,
        ];
    }
}
