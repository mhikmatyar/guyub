<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePatrolGroupRequest;
use App\Http\Requests\Admin\UpdatePatrolGroupPinRequest;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use App\Support\Weekday;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kelompok ronda per periode jadwal (F-03): nomor, hari tugas, nama tampil, dan PIN akun bersama.
 */
class PatrolGroupController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        $today = CarbonImmutable::now($context->require()->timezone)->toDateString();
        $periods = PatrolPeriod::query()->withCount('groups')->orderByDesc('starts_on')->get();
        $selected = $this->selectPeriod($periods, $request->query('periode'), $today);

        return Inertia::render('Admin/PatrolGroups/Index', [
            'today' => $today,
            'maxGroups' => SavePatrolGroupRequest::MAX_NUMBER,
            'weekdays' => array_map(fn (int $day) => ['value' => $day, 'label' => Weekday::label($day)], [1, 2, 3, 4, 5, 6, 0]),
            'periods' => $periods->map(fn (PatrolPeriod $period) => [
                ...$this->periodData($period, $today),
                'groups_count' => $period->groups_count,
            ])->all(),
            'selected' => $selected === null ? null : [
                ...$this->periodData($selected, $today),
                'groups' => $selected->groups()
                    ->withCount(['members', 'sessions'])
                    ->withExists(['members as has_attending_members' => fn ($members) => $members->withTrashed()->has('attendedSessions')])
                    ->orderBy('number')
                    ->get()
                    ->map(fn (PatrolGroup $group) => [
                        'id' => $group->id,
                        'number' => $group->number,
                        'weekday' => $group->weekday,
                        'weekday_label' => Weekday::label($group->weekday),
                        'display_name' => $group->display_name,
                        'members_count' => $group->members_count,
                        'can_delete' => $group->sessions_count === 0 && ! $group->has_attending_members,
                    ])
                    ->all(),
            ],
        ]);
    }

    /**
     * Rincian satu kelompok: daftar anggotanya.
     */
    public function show(PatrolGroup $group, TenantContext $context): Response
    {
        $today = CarbonImmutable::now($context->require()->timezone)->toDateString();
        $period = $group->period;

        return Inertia::render('Admin/PatrolGroups/Show', [
            'group' => [
                'id' => $group->id,
                'number' => $group->number,
                'display_name' => $group->display_name,
                'weekday_label' => Weekday::label($group->weekday),
            ],
            'period' => $this->periodData($period, $today),
            // Kelompok lain di periode yang sama, sebagai tujuan pindah anggota.
            'siblings' => $period->groups()
                ->whereKeyNot($group->getKey())
                ->orderBy('number')
                ->get()
                ->map(fn (PatrolGroup $sibling) => ['id' => $sibling->id, 'display_name' => $sibling->display_name])
                ->all(),
            'members' => $group->members()
                ->withCount('attendedSessions')
                ->orderBy('name')
                ->get()
                ->map(fn (PatrolMember $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'phone' => $member->phone,
                    'attended_count' => $member->attended_sessions_count,
                ])
                ->all(),
        ]);
    }

    public function store(SavePatrolGroupRequest $request, PatrolPeriod $period): RedirectResponse
    {
        $group = PatrolGroup::query()->create([
            'patrol_period_id' => $period->id,
            'number' => $request->integer('number'),
            'weekday' => $request->integer('weekday'),
            'display_name' => $request->displayName(),
            'pin_hash' => $request->string('pin')->toString(),
        ]);

        return back()->with('status', "{$group->display_name} ditambahkan.");
    }

    public function update(SavePatrolGroupRequest $request, PatrolGroup $group): RedirectResponse
    {
        $group->update([
            'number' => $request->integer('number'),
            'weekday' => $request->integer('weekday'),
            'display_name' => $request->displayName(),
        ]);

        return back()->with('status', "{$group->display_name} diperbarui.");
    }

    /**
     * Ganti PIN. Login kelompok yang masih aktif langsung gugur (lihat App\Support\PatrolAccess).
     */
    public function updatePin(UpdatePatrolGroupPinRequest $request, PatrolGroup $group, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $group, $audit): void {
            $group->update(['pin_hash' => $request->string('pin')->toString()]);

            // PIN-nya sendiri tidak pernah dicatat.
            $audit->record('patrol_group.pin_changed', $group);
        });

        return back()->with('status', "PIN {$group->display_name} diganti. Petugas yang sedang masuk harus login lagi dengan PIN baru.");
    }

    public function destroy(PatrolGroup $group): RedirectResponse
    {
        // Riwayat sesi ronda tidak boleh ikut terhapus.
        if ($group->sessions()->exists()) {
            return back()->withErrors(['group' => "{$group->display_name} sudah punya riwayat sesi ronda, jadi tidak bisa dihapus."]);
        }

        // Anggota (termasuk yang sudah dihapus) yang pernah hadir di sesi kelompok lain: kehadirannya harus tetap ada.
        if ($group->members()->withTrashed()->has('attendedSessions')->exists()) {
            return back()->withErrors(['group' => "{$group->display_name} punya anggota yang pernah tercatat hadir ronda, jadi tidak bisa dihapus."]);
        }

        $name = $group->display_name;
        $group->delete();

        return back()->with('status', "{$name} dihapus.");
    }

    /**
     * Periode yang ditampilkan: pilihan admin; bila tidak ada, yang sedang berjalan,
     * lalu yang paling dekat akan datang, lalu yang terakhir.
     *
     * @param  Collection<int, PatrolPeriod>  $periods  terbaru di atas
     */
    private function selectPeriod(Collection $periods, mixed $requested, string $today): ?PatrolPeriod
    {
        return $periods->firstWhere('id', (int) $requested)
            ?? $periods->first(fn (PatrolPeriod $period) => $this->status($period, $today) === 'current')
            ?? $periods->last(fn (PatrolPeriod $period) => $this->status($period, $today) === 'upcoming')
            ?? $periods->first();
    }

    /**
     * @return array{id: int, starts_on: string, ends_on: string, status: string}
     */
    private function periodData(PatrolPeriod $period, string $today): array
    {
        return [
            'id' => $period->id,
            'starts_on' => $period->starts_on->toDateString(),
            'ends_on' => $period->ends_on->toDateString(),
            'status' => $this->status($period, $today),
        ];
    }

    private function status(PatrolPeriod $period, string $today): string
    {
        return match (true) {
            $period->starts_on->toDateString() > $today => 'upcoming',
            $period->ends_on->toDateString() < $today => 'past',
            default => 'current',
        };
    }
}
