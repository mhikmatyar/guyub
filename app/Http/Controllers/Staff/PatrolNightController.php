<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PatrolGroup;
use App\Services\AuditLogger;
use App\Services\PatrolNightOverview;
use App\Services\PatrolSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tindakan pengurus (bendahara atau admin) atas malam ronda: membuka sesi pengganti saat
 * tukar jadwal (F-03) dan mencatat "Tidak ada sesi" beserta alasannya (F-04).
 */
class PatrolNightController extends Controller
{
    public function __construct(
        private readonly PatrolSessionService $sessions,
        private readonly AuditLogger $audit,
    ) {}

    public function storeSubstitute(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['group_id' => ['required', 'integer']],
            ['group_id.required' => 'Pilih kelompok penggantinya.', 'group_id.integer' => 'Pilih kelompok penggantinya.'],
        );

        // Kelompok perumahan lain tidak terlihat oleh query ber-scope tenant, jadi dijawab 404.
        $group = PatrolGroup::query()->findOrFail($data['group_id']);

        $session = DB::transaction(function () use ($group) {
            $session = $this->sessions->openSubstitute($group);
            $this->audit->record('patrol_session.substitute_opened', $session, newValues: [
                'date' => $session->date->toDateString(),
                'patrol_group_id' => $group->getKey(),
                'group' => $group->display_name,
            ]);

            return $session;
        });

        return back()->with('status', "Sesi pengganti dibuka untuk {$group->display_name}. Kelompok itu sekarang bisa masuk dan mulai mencatat.");
    }

    public function storeNoSession(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:'.PatrolNightOverview::MAX_REASON],
        ], [
            'date.required' => 'Tanggal malamnya belum dipilih.',
            'date.date_format' => 'Tanggal tidak dikenali.',
            'reason.required' => 'Isi alasan kenapa malam itu tidak ada ronda.',
            'reason.max' => 'Alasan paling panjang '.PatrolNightOverview::MAX_REASON.' huruf.',
        ]);

        DB::transaction(function () use ($data): void {
            $session = $this->sessions->markNoSession($data['date'], $data['reason']);
            $this->audit->record('patrol_session.no_session_recorded', $session, newValues: [
                'date' => $session->date->toDateString(),
                'reason' => $session->no_session_reason,
            ]);
        });

        return back()->with('status', 'Dicatat: tidak ada ronda malam itu.');
    }
}
