<?php

namespace App\Services;

use App\Enums\PatrolSessionStatus;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Support\Weekday;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rekap aktivitas per kelompok ronda dalam satu periode jadwal (PRD F-14):
 * jumlah sesi, total terkumpul, kehadiran anggota, dan selisih uang.
 */
class PatrolGroupRecapService
{
    /**
     * Periode jadwal yang ada, terbaru dulu.
     *
     * @return list<array{id: int, starts_on: string, ends_on: string, is_active: bool}>
     */
    public function periods(): array
    {
        return PatrolPeriod::query()
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PatrolPeriod $period) => [
                'id' => $period->id,
                'starts_on' => $period->starts_on->toDateString(),
                'ends_on' => $period->ends_on->toDateString(),
                'is_active' => $period->is_active,
            ])
            ->all();
    }

    /**
     * Periode bawaan: yang aktif; bila tidak ada, yang terbaru.
     */
    public function defaultPeriod(): ?PatrolPeriod
    {
        return PatrolPeriod::query()->orderByDesc('is_active')->orderByDesc('starts_on')->orderByDesc('id')->first();
    }

    /**
     * Rekap semua kelompok di satu periode. Kelompok yang belum pernah bertugas tetap tampil dengan nilai 0.
     *
     * @return array<string, mixed>
     */
    public function recap(PatrolPeriod $period): array
    {
        $groups = PatrolGroup::query()->where('patrol_period_id', $period->id)->with('members')->orderBy('number')->get();

        // Sesi yang sungguh dijalankan kelompok itu (termasuk sesi pengganti); "tidak ada ronda" bukan sesi.
        $sessions = PatrolSession::query()
            ->whereIn('patrol_group_id', $groups->modelKeys())
            ->where('status', '!=', PatrolSessionStatus::NoSession)
            ->get()
            ->groupBy('patrol_group_id');

        $attendance = $this->attendance($sessions->flatten(1)->pluck('id'));

        $rows = $groups->map(function (PatrolGroup $group) use ($sessions, $attendance): array {
            /** @var Collection<int, PatrolSession> $own */
            $own = $sessions->get($group->id, collect());
            $confirmed = $own->where('status', PatrolSessionStatus::Confirmed);
            $differing = $confirmed->filter(fn (PatrolSession $session) => (int) $session->difference !== 0);
            $present = $attendance->get($group->id, collect());

            // Anggota sekarang, ditambah anggota yang sudah dihapus tetapi pernah hadir di periode ini.
            $members = $group->members->map(fn (PatrolMember $member) => ['name' => $member->name, 'present' => (int) ($present[$member->id]['present'] ?? 0), 'removed' => false]);
            $removed = $present->reject(fn (array $row, int $id) => $group->members->contains('id', $id))
                ->map(fn (array $row) => ['name' => $row['name'], 'present' => $row['present'], 'removed' => true]);
            $members = $members->concat($removed->values())->values();

            $count = $own->count();
            $possible = $count * $group->members->count();
            $attended = (int) $members->sum('present');

            return [
                'id' => $group->id,
                'name' => $group->display_name,
                'weekday' => Weekday::label($group->weekday),
                'members_count' => $group->members->count(),
                'sessions' => $count,
                'recorded' => (int) $own->sum('recorded_total'),
                'received' => (int) $confirmed->sum('received_amount'),
                'attendance' => [
                    'present' => $attended,
                    'possible' => $possible,
                    // Rata-rata petugas yang hadir tiap sesi, satu angka di belakang koma dikali 10 (bilangan bulat).
                    'average_tenths' => $count === 0 ? 0 : (int) round($attended * 10 / $count),
                    'percent' => $possible === 0 ? 0 : min(100, (int) round($attended * 100 / $possible)),
                ],
                'members' => $members->all(),
                'differences' => [
                    'count' => $differing->count(),
                    'total' => (int) $differing->sum('difference'),
                ],
            ];
        });

        return [
            'period' => [
                'id' => $period->id,
                'starts_on' => $period->starts_on->toDateString(),
                'ends_on' => $period->ends_on->toDateString(),
                'is_active' => $period->is_active,
            ],
            'groups' => $rows->all(),
            'totals' => [
                'sessions' => (int) $rows->sum('sessions'),
                'recorded' => (int) $rows->sum('recorded'),
                'received' => (int) $rows->sum('received'),
                'difference_count' => (int) $rows->sum('differences.count'),
                'difference_total' => (int) $rows->sum('differences.total'),
            ],
        ];
    }

    /**
     * Jumlah hadir per anggota, dikelompokkan per kelompok: [group_id => [member_id => {name, present}]].
     *
     * @param  Collection<int, int>  $sessionIds
     * @return Collection<int, Collection<int, array{name: string, present: int}>>
     */
    private function attendance(Collection $sessionIds): Collection
    {
        if ($sessionIds->isEmpty()) {
            return collect();
        }

        $counts = DB::table('session_attendances')
            ->whereIn('patrol_session_id', $sessionIds)
            ->selectRaw('patrol_member_id, COUNT(*) as present')
            ->groupBy('patrol_member_id')
            ->pluck('present', 'patrol_member_id');

        return PatrolMember::query()
            ->withTrashed()
            ->whereIn('id', $counts->keys())
            ->get()
            ->groupBy('patrol_group_id')
            ->map(fn (Collection $members) => $members->mapWithKeys(fn (PatrolMember $member) => [
                $member->id => ['name' => $member->name, 'present' => (int) $counts[$member->id]],
            ]));
    }
}
