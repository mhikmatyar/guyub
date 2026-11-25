<?php

namespace App\Services;

use App\Enums\PatrolSessionStatus;
use App\Models\Contribution;
use App\Models\House;
use App\Models\PatrolGroup;
use App\Models\PatrolSession;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Data layar petugas untuk satu sesi ronda (input, serah terima, konfirmasi).
 *
 * Ketiga layar memakai bentuk props yang sama supaya tetap bisa dihitung ulang di HP
 * dari catatan yang belum terkirim. Petugas tidak boleh melihat saldo atau tunggakan
 * penghuni (PRD §4): yang dikirim hanya kode rumah, nama penghuni, dan nominal malam ini.
 */
class PatrolScreenData
{
    public function __construct(
        private readonly PatrolSessionService $sessions,
        private readonly TenantContext $context,
    ) {}

    /**
     * Sesi malam ini milik kelompok ini yang sudah punya daftar hadir; null bila belum ada.
     */
    public function tonightSessionOf(PatrolGroup $group): ?PatrolSession
    {
        $session = $this->sessions->sessionOn($this->sessions->nightDate());

        if ($session === null || $session->patrol_group_id !== $group->getKey() || ! $session->attendees()->exists()) {
            return null;
        }

        return $session;
    }

    /**
     * Sesi yang dibuka layar petugas: sesi malam ini bila $sessionId kosong, atau sesi tertentu
     * (mis. malam sebelumnya yang belum diserahkan, T-70). Sesi lain di luar kelompok ini tidak
     * pernah dikembalikan; null juga bila belum ada daftar hadir.
     */
    public function workingSessionOf(PatrolGroup $group, ?int $sessionId): ?PatrolSession
    {
        if ($sessionId === null) {
            return $this->tonightSessionOf($group);
        }

        $session = PatrolSession::query()->find($sessionId);

        if ($session === null || $session->patrol_group_id !== $group->getKey() || ! $session->attendees()->exists()) {
            return null;
        }

        return $session;
    }

    /**
     * @return array{session: array<string, mixed>, attendees: list<string>, quickAmounts: list<int>, maxAmount: int, blocks: list<array<string, mixed>>}
     */
    public function props(PatrolSession $session): array
    {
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

        return [
            'session' => [
                'id' => $session->id,
                'date' => $date,
                'status' => $session->status->value,
                // Nominal hanya bisa diubah selama laporan belum diserahkan.
                'editable' => $session->status === PatrolSessionStatus::Open,
            ],
            'attendees' => $session->attendees()->orderBy('name')->pluck('name')->all(),
            'quickAmounts' => $this->context->require()->quickAmounts(),
            'maxAmount' => ContributionSyncService::MAX_AMOUNT,
            'blocks' => $blocks,
        ];
    }
}
