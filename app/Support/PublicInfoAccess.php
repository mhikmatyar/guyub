<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Kode akses halaman info warga (PRD F-12, opsional). Kode disimpan sebagai hash di
 * `tenants.public_access_code`; HP yang sudah memasukkan kode benar diingat lewat cookie.
 */
class PublicInfoAccess
{
    public const COOKIE_DAYS = 30;

    public const MIN_LENGTH = 4;

    public const MAX_LENGTH = 32;

    public static function isProtected(Tenant $tenant): bool
    {
        return filled($tenant->public_access_code);
    }

    /**
     * Boleh melihat tanpa memasukkan kode: tidak ada kode, sudah login (pengurus atau kelompok ronda),
     * atau HP ini sudah pernah memasukkan kode yang masih berlaku.
     */
    public static function allows(Request $request, Tenant $tenant): bool
    {
        if (! self::isProtected($tenant)) {
            return true;
        }

        if ($request->user() !== null || Auth::guard(PatrolAccess::GUARD)->check()) {
            return true;
        }

        $cookie = $request->cookie(self::cookieName($tenant));

        return is_string($cookie) && hash_equals(self::token($tenant), $cookie);
    }

    public static function cookie(Tenant $tenant): Cookie
    {
        return cookie(self::cookieName($tenant), self::token($tenant), self::COOKIE_DAYS * 24 * 60, '/'.$tenant->slug, null, null, true, false, 'lax');
    }

    public static function cookieName(Tenant $tenant): string
    {
        return 'guyub_info_'.$tenant->getKey();
    }

    /**
     * Isi cookie diturunkan dari hash kode, jadi mengganti kode otomatis membatalkan cookie lama.
     */
    private static function token(Tenant $tenant): string
    {
        return hash('sha256', (string) $tenant->public_access_code);
    }
}
