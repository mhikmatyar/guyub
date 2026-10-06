<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePatrolMemberRequest;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use Illuminate\Http\RedirectResponse;

/**
 * Anggota kelompok ronda (F-03).
 */
class PatrolMemberController extends Controller
{
    public function store(SavePatrolMemberRequest $request, PatrolGroup $group): RedirectResponse
    {
        $member = $group->members()->create($request->safe()->only(['name', 'phone']));

        return back()->with('status', "{$member->name} ditambahkan ke {$group->display_name}.");
    }

    public function update(SavePatrolMemberRequest $request, PatrolMember $member): RedirectResponse
    {
        $from = $member->group;
        $target = $request->targetGroup();

        $member->update([
            ...$request->safe()->only(['name', 'phone']),
            'patrol_group_id' => $target->getKey(),
        ]);

        return back()->with('status', $target->is($from)
            ? "Data {$member->name} diperbarui."
            : "{$member->name} dipindah ke {$target->display_name}.");
    }

    public function destroy(PatrolMember $member): RedirectResponse
    {
        $name = $member->name;

        // Yang pernah hadir di sesi ronda hanya disembunyikan, supaya catatan kehadirannya tetap ada.
        if ($member->attendedSessions()->exists()) {
            $member->delete();
        } else {
            $member->forceDelete();
        }

        return back()->with('status', "{$name} dihapus dari kelompok.");
    }
}
