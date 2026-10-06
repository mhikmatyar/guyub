<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Dipakai semua model domain yang punya kolom `tenant_id`.
 *
 * - Query otomatis dibatasi ke tenant aktif (TenantScope).
 * - `tenant_id` otomatis diisi saat membuat data baru.
 * - Menulis data untuk tenant lain ketika ada tenant aktif akan ditolak.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', $context->require()->getKey());

                return;
            }

            if ($context->has() && (int) $model->getAttribute('tenant_id') !== $context->id()) {
                throw new LogicException('Tidak boleh membuat data untuk tenant lain dari tenant yang sedang aktif.');
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
