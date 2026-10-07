<?php

namespace App\Services;

use App\Enums\PatrolSessionStatus;
use App\Models\PatrolGroup;
use App\Models\PatrolSession;
use App\Support\PatrolAccess;
use App\Support\Weekday;

/**
 * Keadaan malam ronda untuk pengurus (F-03, F-04): malam ini, malam yang terlewat tanpa
 * keterangan, dan malam yang dicatat tidak ada ronda. Dipakai tab Setoran bendahara dan beranda admin.
 */
class PatrolNightOverview
{
    /** Berapa hari ke belakang yang diperiksa. */
    public const LOOKBACK_DAYS = 30;

    public const MAX_REASON = 255;

    public function __construct(private readonly PatrolSessionService $sessions) {}

    /**
     * @return array{tonight: array<string, mixed>, missed: list<string>, noSession: list<array{date: string, reason: ?string}>, groups: list<array<string, mixed>>, maxReason: int}
     */
    public function props(): array
    {
        $night = $this->sessions->nightDate();
        $session = $this->sessions->sessionOn($night);
        $groups = PatrolAccess::loginableGroups($night)->get();
        $scheduled = $groups->firstWhere('weekday', $night->dayOfWeek);

        return [
            'tonight' => [
                'date' => $night->toDateString(),
                // 'none' = belum ada sesi maupun keterangan
                'status' => $session?->status->value ?? 'none',
                'group' => $session?->group?->display_name,
                'substitute' => $session?->group !== null && $session->group->weekday !== $night->dayOfWeek,
                'scheduled_group' => $scheduled?->display_name,
                'reason' => $session?->no_session_reason,
            ],
            'missed' => $this->sessions->missedNights(self::LOOKBACK_DAYS),
            'noSession' => PatrolSession::query()
                ->where('status', PatrolSessionStatus::NoSession)
                ->whereDate('date', '>=', $night->subDays(self::LOOKBACK_DAYS)->toDateString())
                ->orderByDesc('date')
                ->get()
                ->map(fn (PatrolSession $row) => ['date' => $row->date->toDateString(), 'reason' => $row->no_session_reason])
                ->all(),
            'groups' => $groups->map(fn (PatrolGroup $group) => [
                'id' => $group->id,
                'name' => $group->display_name,
                'weekday' => Weekday::label($group->weekday),
                'scheduled' => $group->weekday === $night->dayOfWeek,
            ])->all(),
            'maxReason' => self::MAX_REASON,
        ];
    }
}
