<?php

namespace App\Http\Controllers\Patrol;

use App\Http\Controllers\Controller;
use App\Models\Contribution;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolSession;
use App\Support\PatrolAccess;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Riwayat sesi ronda milik kelompok yang sedang masuk (F-04, PRD §4).
 *
 * Petugas hanya melihat sesi kelompoknya sendiri, dan hanya apa yang mereka catat:
 * tanggal, petugas hadir, dan nominal per rumah malam itu. Saldo, tunggakan, nama
 * penghuni, dan hasil pencocokan uang oleh bendahara tidak pernah ikut.
 */
class HistoryController extends Controller
{
    private const PER_PAGE = 20;

    public function index(): Response
    {
        $sessions = PatrolSession::query()
            ->where('patrol_group_id', $this->group()->getKey())
            ->with(['attendees' => fn ($query) => $query->orderBy('name')])
            ->withCount([
                'contributions as houses_paid' => fn ($query) => $query->where('amount', '>', 0),
                'contributions as houses_empty' => fn ($query) => $query->where('amount', 0),
            ])
            ->orderByDesc('date')
            ->paginate(self::PER_PAGE)
            ->through(fn (PatrolSession $session) => $this->summary($session));

        return Inertia::render('Patrol/History', ['sessions' => $sessions]);
    }

    public function show(PatrolSession $session): Response
    {
        // Sesi kelompok lain (termasuk lewat ID di URL) tidak boleh dibuka.
        abort_if($session->patrol_group_id !== $this->group()->getKey(), 403, 'Sesi ini bukan milik kelompok Anda.');

        $session->load(['attendees' => fn ($query) => $query->orderBy('name')])->loadCount([
            'contributions as houses_paid' => fn ($query) => $query->where('amount', '>', 0),
            'contributions as houses_empty' => fn ($query) => $query->where('amount', 0),
        ]);

        $blocks = Contribution::query()
            ->where('patrol_session_id', $session->getKey())
            ->with('house:id,block,number,code')
            ->get()
            ->sortBy(fn (Contribution $contribution) => $contribution->house->code, SORT_NATURAL)
            ->groupBy(fn (Contribution $contribution) => $contribution->house->block)
            ->map(fn ($contributions, string $block) => [
                'block' => $block,
                'houses' => $contributions->map(fn (Contribution $contribution) => [
                    'code' => $contribution->house->code,
                    'number' => $contribution->house->number,
                    'amount' => $contribution->amount,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        // Rumah berpenghuni pada malam itu: pembanding untuk "N / 74 rumah" dan jumlah yang belum dicek.
        $houses = Occupancy::query()->activeOn($session->date->toDateString())->distinct()->count('house_id');

        return Inertia::render('Patrol/HistoryShow', [
            'session' => $this->summary($session) + ['houses' => $houses],
            'blocks' => $blocks,
        ]);
    }

    /**
     * @return array{id: int, date: string, status: string, total: int, houses_paid: int, houses_empty: int, attendees: list<string>}
     */
    private function summary(PatrolSession $session): array
    {
        return [
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'status' => $session->status->value,
            'total' => $session->recorded_total,
            'houses_paid' => $session->houses_paid,
            'houses_empty' => $session->houses_empty,
            'attendees' => $session->attendees->pluck('name')->all(),
        ];
    }

    private function group(): PatrolGroup
    {
        return Auth::guard(PatrolAccess::GUARD)->user();
    }
}
