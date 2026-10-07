<?php

namespace App\Http\Controllers\Patrol;

use App\Http\Controllers\Controller;
use App\Models\PatrolSession;
use App\Services\ContributionSyncService;
use App\Support\PatrolAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Endpoint sinkron batch dari HP petugas (F-13). Dipanggil lewat fetch, jadi selalu menjawab JSON.
 */
class SyncController extends Controller
{
    public function __invoke(Request $request, PatrolSession $session, ContributionSyncService $sync): JsonResponse
    {
        $group = Auth::guard(PatrolAccess::GUARD)->user();

        // Akun kelompok hanya boleh mengisi sesi yang dipegang kelompoknya sendiri.
        if ($session->patrol_group_id !== $group->getKey()) {
            return response()->json(['message' => 'Sesi ini bukan milik kelompok Anda.'], 403);
        }

        $entries = $request->input('entries');

        if (! is_array($entries) || $entries === [] || ! array_is_list($entries)) {
            return response()->json(['message' => 'Tidak ada catatan yang dikirim.', 'errors' => ['entries' => ['Tidak ada catatan yang dikirim.']]], 422);
        }

        if (count($entries) > ContributionSyncService::MAX_ENTRIES) {
            return response()->json(['message' => 'Terlalu banyak catatan dalam satu kiriman.', 'errors' => ['entries' => ['Terlalu banyak catatan dalam satu kiriman.']]], 422);
        }

        $locked = $sync->lockedReason($session);

        if ($locked !== null) {
            // 409: HP berhenti mencoba mengirim ulang dan memberi tahu petugas.
            return response()->json(['message' => $locked, 'locked' => true, 'session' => ['id' => $session->id, 'status' => $session->status->value]], 409);
        }

        return response()->json($sync->sync($session, $group, $entries));
    }
}
