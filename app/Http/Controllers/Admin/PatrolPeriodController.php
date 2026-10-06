<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePatrolPeriodRequest;
use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Periode jadwal ronda (F-03): rentang tanggal berlakunya satu susunan kelompok.
 * Rotasi = membuat periode baru; periode lama beserta sesi-sesinya tidak disentuh.
 */
class PatrolPeriodController extends Controller
{
    public function store(SavePatrolPeriodRequest $request): RedirectResponse
    {
        $source = $request->copySource();

        $period = DB::transaction(function () use ($request, $source): PatrolPeriod {
            $period = PatrolPeriod::query()->create([
                ...$request->safe()->only(['starts_on', 'ends_on']),
                'is_active' => true,
            ]);

            if ($source !== null) {
                $this->copyGroups($source, $period, $request->boolean('copy_members'));
            }

            return $period;
        });

        return redirect(TenantUrl::route('admin.patrol-groups.index', ['periode' => $period->id]))
            ->with('status', $source === null
                ? 'Periode jadwal tersimpan. Lanjutkan dengan menambah kelompok.'
                : 'Periode jadwal tersimpan dengan susunan kelompok salinan. Sesuaikan anggotanya bila ada yang berubah.');
    }

    public function update(SavePatrolPeriodRequest $request, PatrolPeriod $period): RedirectResponse
    {
        $period->update($request->safe()->only(['starts_on', 'ends_on']));

        return redirect(TenantUrl::route('admin.patrol-groups.index', ['periode' => $period->id]))
            ->with('status', 'Tanggal periode diperbarui.');
    }

    /**
     * Salin kelompok (nomor, hari tugas, nama, PIN) dan, bila diminta, anggotanya.
     * Yang dibuat adalah baris baru: kelompok dan anggota periode sumber tidak berubah.
     */
    private function copyGroups(PatrolPeriod $source, PatrolPeriod $target, bool $withMembers): void
    {
        $source->groups()->with('members')->orderBy('number')->get()->each(function (PatrolGroup $group) use ($target, $withMembers): void {
            $copy = PatrolGroup::query()->create([
                'patrol_period_id' => $target->id,
                'number' => $group->number,
                'weekday' => $group->weekday,
                'display_name' => $group->display_name,
                // PIN lama tetap berlaku: cast `hashed` tidak meng-hash ulang nilai yang sudah berupa hash.
                'pin_hash' => $group->pin_hash,
            ]);

            if ($withMembers) {
                $copy->members()->createMany($group->members->map->only(['name', 'phone'])->all());
            }
        });
    }
}
