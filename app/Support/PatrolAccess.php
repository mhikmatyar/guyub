<?php

namespace App\Support;

use App\Models\PatrolGroup;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Aturan akses akun kelompok ronda (guard `patrol`).
 *
 * Akun dipakai bersama oleh anggota yang bertugas, jadi loginnya hanya berlaku
 * "sampai pagi": sampai jam batas berikutnya (bawaan 12.00, sama dengan batas
 * pergantian tanggal sesi ronda) dan langsung gugur bila PIN kelompok diganti.
 */
class PatrolAccess
{
    public const GUARD = 'patrol';

    private const SESSION_EXPIRES_AT = 'patrol.expires_at';

    private const SESSION_PIN_FINGERPRINT = 'patrol.pin_fingerprint';

    /**
     * Kelompok yang boleh login hari ini: milik periode jadwal yang aktif dan sedang berjalan.
     *
     * @return Builder<PatrolGroup>
     */
    public static function loginableGroups(?CarbonInterface $now = null): Builder
    {
        $today = self::localNow($now)->toDateString();

        return PatrolGroup::query()
            ->whereHas('period', fn (Builder $period) => $period
                ->where('is_active', true)
                ->whereDate('starts_on', '<=', $today)
                ->whereDate('ends_on', '>=', $today))
            ->orderBy('number');
    }

    /**
     * Waktu berakhirnya login: jam batas berikutnya setelah $now.
     */
    public static function expiresAt(?CarbonInterface $now = null): CarbonImmutable
    {
        $now = self::localNow($now);
        $cutoff = $now->setTime((int) config('guyub.patrol.cutoff_hour'), 0);

        return $now->lt($cutoff) ? $cutoff : $cutoff->addDay();
    }

    public static function start(Session $session, PatrolGroup $group): void
    {
        Auth::guard(self::GUARD)->login($group);

        $session->put(self::SESSION_EXPIRES_AT, self::expiresAt()->getTimestamp());
        $session->put(self::SESSION_PIN_FINGERPRINT, self::fingerprint($group));
    }

    /**
     * Masih berlaku bila belum lewat jam batas dan PIN belum diganti sejak login.
     */
    public static function isValid(Session $session, PatrolGroup $group): bool
    {
        $expiresAt = (int) $session->get(self::SESSION_EXPIRES_AT, 0);

        return $expiresAt > now()->getTimestamp()
            && hash_equals((string) $session->get(self::SESSION_PIN_FINGERPRINT, ''), self::fingerprint($group));
    }

    public static function end(Session $session): void
    {
        Auth::guard(self::GUARD)->logout();

        $session->forget([self::SESSION_EXPIRES_AT, self::SESSION_PIN_FINGERPRINT]);
    }

    private static function fingerprint(PatrolGroup $group): string
    {
        return hash('sha256', (string) $group->pin_hash);
    }

    private static function localNow(?CarbonInterface $now): CarbonImmutable
    {
        $timezone = app(TenantContext::class)->get()?->timezone ?? config('app.timezone');

        return CarbonImmutable::instance($now ?? now())->setTimezone($timezone);
    }
}
