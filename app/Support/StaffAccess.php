<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Aturan keberlakuan login pengurus (guard `web`): gugur begitu akunnya
 * dinonaktifkan atau PIN-nya diganti, walau sesi atau cookie "ingat saya" masih ada.
 */
class StaffAccess
{
    public const GUARD = 'web';

    private const SESSION_PIN_FINGERPRINT = 'staff.pin_fingerprint';

    /**
     * Catat sidik PIN yang berlaku saat ini di sesi (saat login, atau saat pengguna mengganti PIN-nya sendiri).
     */
    public static function remember(Session $session, User $user): void
    {
        $session->put(self::SESSION_PIN_FINGERPRINT, self::fingerprint($user));
    }

    public static function isValid(Session $session, User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // Sesi yang dipulihkan dari cookie "ingat saya" belum punya sidik: dicatat sekarang.
        // Cookie itu sendiri sudah tidak berlaku bila PIN diganti (lihat invalidate()).
        if (! $session->has(self::SESSION_PIN_FINGERPRINT)) {
            self::remember($session, $user);

            return true;
        }

        return hash_equals((string) $session->get(self::SESSION_PIN_FINGERPRINT), self::fingerprint($user));
    }

    /**
     * Keluarkan dari guard pengurus saja; login akun kelompok di HP yang sama tidak terpengaruh.
     */
    public static function end(Session $session): void
    {
        Auth::guard(self::GUARD)->logout();

        $session->forget(self::SESSION_PIN_FINGERPRINT);
    }

    /**
     * Batalkan cookie "ingat saya" milik akun ini di semua perangkat.
     */
    public static function invalidateRememberCookies(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private static function fingerprint(User $user): string
    {
        return hash('sha256', (string) $user->pin_hash);
    }
}
