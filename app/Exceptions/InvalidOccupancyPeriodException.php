<?php

namespace App\Exceptions;

use DomainException;

class InvalidOccupancyPeriodException extends DomainException
{
    public function __construct(string $message = 'Tanggal keluar tidak boleh sebelum tanggal masuk.')
    {
        parent::__construct($message);
    }
}
