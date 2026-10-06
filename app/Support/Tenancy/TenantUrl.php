<?php

namespace App\Support\Tenancy;

use App\Enums\Role;
use App\Models\User;

/**
 * Pembuat URL untuk route di bawah /{tenant}/..., memakai perumahan yang sedang aktif.
 */
class TenantUrl
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = []): string
    {
        return route($name, ['tenant' => app(TenantContext::class)->require()->slug, ...$parameters]);
    }

    /**
     * Beranda setelah login. Bendahara didahulukan: orang yang merangkap admin
     * paling sering membuka aplikasi untuk urusan kas.
     */
    public static function homeFor(User $user): string
    {
        return match (true) {
            $user->hasRole(Role::Treasurer) => self::route('treasurer.home'),
            $user->hasRole(Role::Admin) => self::route('admin.home'),
            default => self::route('login'),
        };
    }
}
