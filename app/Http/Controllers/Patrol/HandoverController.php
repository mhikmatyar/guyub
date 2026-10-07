<?php

namespace App\Http\Controllers\Patrol;

use App\Http\Controllers\Controller;
use App\Models\Contribution;
use App\Models\PatrolSession;
use App\Services\PatrolScreenData;
use App\Services\PatrolSessionService;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serah terima laporan ronda ke bendahara (F-05) dan layar konfirmasinya (F-13).
 */
class HandoverController extends Controller
{
    public function __construct(private readonly PatrolScreenData $screen) {}

    /**
     * Ringkasan sebelum diserahkan: total, rumah setor/kosong, petugas hadir.
     */
    public function show(): Response|RedirectResponse
    {
        return $this->render('Patrol/Handover');
    }

    /**
     * Layar konfirmasi setelah diserahkan. Bila laporan masih menunggu sinyal, halaman ini
     * dibuka dari salinan di HP dan statusnya ditentukan di sana.
     */
    public function done(): Response|RedirectResponse
    {
        return $this->render('Patrol/Done');
    }

    /**
     * "Kirim Laporan & Serahkan". Dipanggil lewat fetch (bisa tertunda sampai ada sinyal),
     * jadi menjawab JSON dan aman dikirim ulang.
     */
    public function store(PatrolSession $session, PatrolSessionService $sessions): JsonResponse
    {
        $group = Auth::guard(PatrolAccess::GUARD)->user();

        if ($session->patrol_group_id !== $group->getKey()) {
            return response()->json(['message' => 'Sesi ini bukan milik kelompok Anda.'], 403);
        }

        try {
            $session = $sessions->submit($session);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            return response()->json([
                'message' => $message,
                'unchecked' => $sessions->uncheckedCount($session),
                'errors' => ['session' => [$message]],
            ], 422);
        }

        $amounts = Contribution::query()->where('patrol_session_id', $session->getKey())->pluck('amount');

        return response()->json([
            'session' => [
                'id' => $session->id,
                'status' => $session->status->value,
                'recorded_total' => $session->recorded_total,
                'houses_paid' => $amounts->filter(fn (int $amount) => $amount > 0)->count(),
                'houses_empty' => $amounts->filter(fn (int $amount) => $amount === 0)->count(),
            ],
        ]);
    }

    private function render(string $component): Response|RedirectResponse
    {
        $session = $this->screen->tonightSessionOf(Auth::guard(PatrolAccess::GUARD)->user());

        // Belum absen (atau malam ini bukan milik kelompok ini): mulai dari daftar hadir.
        if ($session === null) {
            return redirect(TenantUrl::route('patrol.attendance'));
        }

        return Inertia::render($component, $this->screen->props($session));
    }
}
