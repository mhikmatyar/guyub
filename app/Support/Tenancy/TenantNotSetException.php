<?php

namespace App\Support\Tenancy;

use LogicException;

class TenantNotSetException extends LogicException
{
    public function __construct(string $message = 'Tenant aktif belum ditetapkan di TenantContext.')
    {
        parent::__construct($message);
    }
}
