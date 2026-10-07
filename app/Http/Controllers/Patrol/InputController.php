<?php

namespace App\Http\Controllers\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\Contribution;
use App\Models\House;
use App\Services\ContributionSyncService;
use App\Services\PatrolSessionService;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Layar input jimpitan (F-04): kotak rumah per blok untuk sesi malam ini.
 *
 * Petugas tidak boleh melihat saldo atau tunggakan penghuni (PRD §4), jadi props
 * hanya memuat kode rumah, nama penghuni, dan nominal yang dicatat malam ini.
 */
class InputController extends Controller
{
    public function __invoke(PatrolSessionService $sessions, TenantContext $context): Response|RedirectResponse
    {
        $group = Auth::guard(PatrolAccess::GUARD)->user();
        $night = $sessions->nightDate();
        $session = $sessions->sessionOn($night);

        // Belum absen (atau malam ini bukan milik kelompok ini): mulai dari daftar hadir.
        if ($session === null || $session->patrol_group_id !== $group->getKey() || ! $session->attendees()->exists()) {
            return redirect(TenantUrl::route('patrol.attendance'));
        }

        $date = $session->date->toDateString();
        $recorded = Contribution::query()->where('patrol_session_id', $session->getKey())->get()->keyBy('house_id');

        $blocks = House::query()
            ->with(['occupancies' => fn ($query) => $query->activeOn($date)])
            ->orderBy('block')
            // Nomor diurutkan seperti angka: 2 sebelum 10.
            ->orderByRaw('LENGTH(number), number')
            ->get()
            ->groupBy('block')
            ->map(fn ($houses, string $block) => [
                'block' => $block,
                'houses' => $houses->map(function (House $house) use ($recorded): array {
                    $occupancy = $house->occupancies->first();
                    $contribution = $recorded->get($house->id);

                    return [
                        'id' => $house->id,
                        'code' => $house->code,
                        'number' => $house->number,
                        // null = tidak berpenghuni malam ini: tampil redup dan tidak bisa diisi.
                        'occupant' => $occupancy?->resident_name,
                        'amount' => $occupancy === null ? null : $contribution?->amount,
                        'updated_at' => $occupancy === null || $contribution === null
                            ? null
                            : CarbonImmutable::instance($contribution->updated_at)->toIso8601String(),
                    ];
                })->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('Patrol/Input', [
            'session' => [
                'id' => $session->id,
                'date' => $date,
                'status' => $session->status->value,
                // Nominal hanya bisa diubah selama laporan belum diserahkan.
                'editable' => $session->status === PatrolSessionStatus::Open,
            ],
            'quickAmounts' => $context->require()->quickAmounts(),
            'maxAmount' => ContributionSyncService::MAX_AMOUNT,
            'blocks' => $blocks,
        ]);
    }
}
