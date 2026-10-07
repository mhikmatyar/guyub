<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\ContributionSource;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Setoran langsung ke bendahara (PRD F-06): warga menitip atau membayar rapel tanpa lewat ronda.
 * Satu setoran = satu baris `contributions` (sumber `direct`) yang menambah saldo penghuni,
 * ditambah satu baris kas masuk `direct_deposit`.
 */
class DirectDepositService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Hari ini menurut jam perumahan.
     */
    public function today(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone($this->context->require()->timezone)->startOfDay();
    }

    /**
     * @param  string  $clientUuid  dibuat sekali per form; kiriman ulang dengan UUID yang sama (klik ganda) tidak membuat setoran kedua
     *
     * @throws ValidationException
     */
    public function record(House $house, int $amount, CarbonInterface|string $date, ?string $note, User $treasurer, string $clientUuid): Contribution
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $date = $day->toDateString();
        $goLive = $this->context->require()->go_live_date;
        $note = trim((string) $note);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari Rp 0.']);
        }

        if ($date > $this->today()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Tanggal setoran belum tiba.']);
        }

        if ($goLive !== null && $date < $goLive->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Tanggal itu sebelum aplikasi mulai dipakai.']);
        }

        if (BookClosing::query()->where('month', $day->format('Y-m'))->exists()) {
            throw ValidationException::withMessages(['date' => 'Bulan itu sudah tutup buku. Perubahan pada bulan yang sudah ditutup hanya bisa lewat koreksi.']);
        }

        $occupancy = Occupancy::query()->where('house_id', $house->getKey())->activeOn($date)->first();

        if ($occupancy === null) {
            throw ValidationException::withMessages(['house_id' => "Rumah {$house->code} tidak berpenghuni pada tanggal itu."]);
        }

        $existing = fn () => Contribution::query()->where('client_uuid', $clientUuid)->first();

        try {
            return DB::transaction(function () use ($existing, $occupancy, $house, $amount, $date, $note, $treasurer, $clientUuid): Contribution {
                if (($duplicate = $existing()) !== null) {
                    return $duplicate;
                }

                $contribution = new Contribution([
                    'occupancy_id' => $occupancy->getKey(),
                    'house_id' => $house->getKey(),
                    'dues_type_id' => DuesType::jimpitan()->getKey(),
                    'date' => $date,
                    'amount' => $amount,
                    'source' => ContributionSource::Direct,
                    'client_uuid' => $clientUuid,
                    'note' => $note === '' ? null : $note,
                ]);
                $contribution->recordedBy()->associate($treasurer);
                $contribution->save();

                CashTransaction::query()->create([
                    'date' => $date,
                    'direction' => CashDirection::In,
                    'amount' => $amount,
                    'kind' => CashKind::DirectDeposit,
                    'contribution_id' => $contribution->getKey(),
                    'description' => "Setoran langsung {$house->code}".($note === '' ? '' : " · {$note}"),
                    'recorded_by' => $treasurer->getKey(),
                ]);

                return $contribution;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan dengan UUID yang sama: yang kalah cepat memakai setoran yang sudah tersimpan.
            return $existing() ?? throw ValidationException::withMessages(['amount' => 'Setoran gagal disimpan. Coba lagi.']);
        }
    }
}
