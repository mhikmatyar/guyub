<?php

namespace App\Http\Controllers\Patrol;

use App\Http\Controllers\Controller;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolSession;
use App\Services\PatrolSessionService;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantUrl;
use App\Support\Weekday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda petugas dan absensi malam ini (F-04). Sesi dibuka saat petugas
 * menyimpan daftar hadir ("Mulai keliling"), bukan saat sekadar login.
 */
class AttendanceController extends Controller
{
    public function __construct(private readonly PatrolSessionService $sessions) {}

    /**
     * Beranda: status ronda malam ini untuk kelompok yang sedang masuk.
     */
    public function home(): Response
    {
        return Inertia::render('Patrol/Home', ['tonight' => $this->tonight($this->group())]);
    }

    /**
     * Daftar anggota untuk dicentang. Bila sesi sudah dibuka anggota lain, centangnya ikut tampil.
     */
    public function create(): Response
    {
        $group = $this->group();
        $tonight = $this->tonight($group);
        $attending = $tonight['session']['attendee_ids'] ?? [];

        $occupied = Occupancy::query()->activeOn($tonight['date'])->distinct()->count('house_id');

        return Inertia::render('Patrol/Attendance', [
            'tonight' => $tonight,
            // Untuk judul layar: "98 rumah berpenghuni · 2 kosong".
            'houses' => [
                'occupied' => $occupied,
                'vacant' => max(0, House::query()->count() - $occupied),
            ],
            'members' => $group->members()->orderBy('name')->get()->map(fn (PatrolMember $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'attending' => in_array($member->id, $attending, true),
            ])->all(),
        ]);
    }

    /**
     * "Mulai keliling": buka (atau lanjutkan) sesi malam ini dan simpan daftar hadir.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'members' => ['present', 'array'],
            'members.*' => ['integer'],
        ], [
            'members.present' => 'Centang paling sedikit satu petugas yang hadir.',
            'members.array' => 'Centang paling sedikit satu petugas yang hadir.',
        ]);

        $group = $this->group();

        // Sesi dan daftar hadir disimpan bersama: absensi yang ditolak tidak meninggalkan sesi kosong.
        DB::transaction(function () use ($group, $data): void {
            $session = $this->sessions->openFor($group);
            $this->sessions->setAttendance($session, $data['members']);
        });

        return redirect(TenantUrl::route('patrol.input'))->with('status', 'Daftar hadir tersimpan. Selamat bertugas.');
    }

    /**
     * @return array{date: string, weekday: string, duty_weekday: string, blocked_reason: ?string, night_note: ?string, session: ?array{id: int, status: string, attendee_ids: list<int>, attendees: list<string>}, previous: ?array{id: int, date: string, houses: int}}
     */
    private function tonight(PatrolGroup $group): array
    {
        $night = $this->sessions->nightDate();
        $session = $this->sessions->sessionOn($night);
        $own = $session !== null && $session->patrol_group_id === $group->getKey() ? $session : null;
        $blocked = $this->sessions->blockedReason($group, $night, $session);

        return [
            'date' => $night->toDateString(),
            'weekday' => Weekday::label($night->dayOfWeek),
            'duty_weekday' => Weekday::label($group->weekday),
            'blocked_reason' => $blocked,
            // Penjelasan jam pergantian malam (pagi hari), hanya bila kelompok ini belum bisa mulai.
            'night_note' => $blocked === null ? null : $this->sessions->morningNote($group),
            'session' => $own === null ? null : $this->sessionData($own, $night),
            'previous' => $this->previousOpen($group, $night),
        ];
    }

    /**
     * Sesi malam sebelumnya milik kelompok ini yang belum diserahkan (bisa dilanjutkan, T-70).
     *
     * @return array{id: int, date: string, houses: int}|null
     */
    private function previousOpen(PatrolGroup $group, \Carbon\CarbonInterface $night): ?array
    {
        $previous = PatrolSession::query()
            ->where('patrol_group_id', $group->getKey())
            ->where('status', 'open')
            ->whereDate('date', '<', $night->toDateString())
            ->orderByDesc('date')
            ->first();

        if ($previous === null) {
            return null;
        }

        return [
            'id' => $previous->id,
            'date' => $previous->date->toDateString(),
            'houses' => $previous->contributions()->count(),
        ];
    }

    /**
     * @return array{id: int, status: string, attendee_ids: list<int>, attendees: list<string>, recorded: int, houses: int}
     */
    private function sessionData(PatrolSession $session, \Carbon\CarbonInterface $night): array
    {
        $attendees = $session->attendees()->orderBy('name')->get();

        return [
            'id' => $session->id,
            'status' => $session->status->value,
            'attendee_ids' => $attendees->pluck('id')->all(),
            'attendees' => $attendees->pluck('name')->all(),
            // Progres cek rumah (mis. 7/74): rumah yang sudah tercatat dari rumah berpenghuni malam itu.
            'recorded' => $session->contributions()->count(),
            'houses' => Occupancy::query()->activeOn($night->toDateString())->distinct()->count('house_id'),
        ];
    }

    private function group(): PatrolGroup
    {
        return Auth::guard(PatrolAccess::GUARD)->user();
    }
}
