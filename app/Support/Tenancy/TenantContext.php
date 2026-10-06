<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * Perumahan (tenant) yang aktif untuk request/proses saat ini.
 *
 * Di-bind sebagai `scoped` di AppServiceProvider sehingga Octane membuat instance
 * baru tiap request. Jangan menyimpan tenant aktif di static property atau singleton.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function forget(): void
    {
        $this->tenant = null;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    /**
     * @throws TenantNotSetException
     */
    public function require(): Tenant
    {
        return $this->tenant ?? throw new TenantNotSetException;
    }

    /**
     * Jalankan callback dengan tenant tertentu, lalu kembalikan tenant sebelumnya.
     * Dipakai oleh seeder, command, dan job.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
