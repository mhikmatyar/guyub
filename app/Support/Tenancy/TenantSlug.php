<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Alamat perumahan di URL (slug): aturan penulisannya, penggantian oleh admin, dan alamat lama.
 *
 * Alamat lama disimpan di tabel `tenant_slug_redirects`: tetap milik perumahan itu (tidak bisa
 * dipakai perumahan lain) dan dialihkan ke alamat baru oleh middleware ResolveTenant. Tabel ini
 * dibaca sebelum perumahan aktif diketahui, jadi sengaja tidak memakai model ber-scope tenant.
 */
class TenantSlug
{
    public const TABLE = 'tenant_slug_redirects';

    public const MAX_LENGTH = 50;

    /** Bentuk yang sama dengan pola {tenant} di routes/web.php. */
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Kata yang tidak boleh menjadi alamat perumahan karena dipakai aplikasi atau folder publik. */
    public const RESERVED = ['up', 'build', 'icons', 'storage', 'api', 'admin', 'login'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Aturan validasi alamat perumahan. $tenant = perumahan yang sedang mengganti alamatnya
     * (null saat membuat perumahan baru).
     *
     * @return list<mixed>
     */
    public static function rules(?Tenant $tenant = null): array
    {
        return [
            'required',
            'string',
            'max:'.self::MAX_LENGTH,
            'regex:'.self::PATTERN,
            Rule::notIn(self::RESERVED),
            Rule::unique('tenants', 'slug')->ignore($tenant?->getKey()),
            // Alamat lama perumahan lain masih dialihkan ke perumahan itu; alamat lama sendiri boleh dipakai lagi.
            function (string $attribute, mixed $value, Closure $fail) use ($tenant): void {
                $taken = DB::table(self::TABLE)
                    ->where('slug', $value)
                    ->when($tenant !== null, fn ($query) => $query->where('tenant_id', '!=', $tenant->getKey()))
                    ->exists();

                if ($taken) {
                    $fail(self::messages()['slug.unique']);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'slug.required' => 'Alamat perumahan wajib diisi.',
            'slug.max' => 'Alamat perumahan paling panjang '.self::MAX_LENGTH.' huruf.',
            'slug.regex' => 'Alamat perumahan hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.',
            'slug.not_in' => 'Alamat itu dipakai aplikasi. Pilih yang lain.',
            'slug.unique' => 'Alamat itu sudah dipakai perumahan lain.',
        ];
    }

    /**
     * Perumahan yang dulu memakai alamat ini; null bila alamat itu tidak pernah dipakai.
     */
    public static function tenantForOldSlug(string $slug): ?Tenant
    {
        $tenantId = DB::table(self::TABLE)->where('slug', $slug)->value('tenant_id');

        return $tenantId === null ? null : Tenant::query()->find($tenantId);
    }

    /**
     * Ganti alamat perumahan. Alamat lama disimpan untuk dialihkan, dan perubahan dicatat di audit log.
     * Mengembalikan false bila alamatnya tidak berubah.
     */
    public function change(Tenant $tenant, string $newSlug): bool
    {
        $oldSlug = $tenant->slug;

        if ($oldSlug === $newSlug) {
            return false;
        }

        DB::transaction(function () use ($tenant, $oldSlug, $newSlug): void {
            $now = now();

            // Kembali ke alamat lama sendiri: alamat itu berhenti menjadi pengalihan.
            DB::table(self::TABLE)->where('slug', $newSlug)->where('tenant_id', $tenant->getKey())->delete();
            DB::table(self::TABLE)->insert(['tenant_id' => $tenant->getKey(), 'slug' => $oldSlug, 'created_at' => $now, 'updated_at' => $now]);

            $tenant->slug = $newSlug;
            $tenant->save();

            $this->audit->record('tenant.slug_changed', $tenant, ['slug' => $oldSlug], ['slug' => $newSlug]);
        });

        return true;
    }
}
