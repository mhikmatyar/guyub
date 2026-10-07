<?php

namespace App\Services\Cash;

use App\Models\BookClosing;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Aturan tanggal untuk pencatatan baru di buku kas (setoran langsung, pengeluaran):
 * tidak di masa depan, tidak sebelum tanggal mulai pakai, dan tidak di bulan yang sudah tutup buku.
 */
class CashDateGuard
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Hari ini menurut jam perumahan.
     */
    public function today(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone($this->context->require()->timezone)->startOfDay();
    }

    public function isClosed(string $month): bool
    {
        return BookClosing::query()->where('month', $month)->exists();
    }

    /**
     * @param  string  $errorKey  nama field tanggal di form
     *
     * @throws ValidationException
     */
    public function assertOpen(CarbonInterface|string $date, string $errorKey = 'date'): CarbonImmutable
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $goLive = $this->context->require()->go_live_date;

        if ($day->toDateString() > $this->today()->toDateString()) {
            throw ValidationException::withMessages([$errorKey => 'Tanggal itu belum tiba.']);
        }

        if ($goLive !== null && $day->toDateString() < $goLive->toDateString()) {
            throw ValidationException::withMessages([$errorKey => 'Tanggal itu sebelum aplikasi mulai dipakai.']);
        }

        if ($this->isClosed($day->format('Y-m'))) {
            throw ValidationException::withMessages([$errorKey => 'Bulan itu sudah tutup buku. Perubahan pada bulan yang sudah ditutup hanya bisa lewat koreksi.']);
        }

        return $day;
    }
}
