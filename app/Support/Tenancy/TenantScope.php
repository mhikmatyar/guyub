<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Membatasi semua query model domain ke tenant aktif.
 *
 * Tanpa tenant aktif, query sengaja gagal (bukan mengembalikan data semua
 * perumahan) supaya kebocoran antar tenant tidak terjadi diam-diam.
 */
class TenantScope implements Scope
{
    /**
     * @throws TenantNotSetException
     */
    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class)->require();

        $builder->where($model->qualifyColumn('tenant_id'), $tenant->getKey());
    }
}
