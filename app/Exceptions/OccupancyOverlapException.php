<?php

namespace App\Exceptions;

use DomainException;

class OccupancyOverlapException extends DomainException
{
    public function __construct(string $message = 'Periode penghunian bertabrakan dengan periode lain di rumah yang sama.')
    {
        parent::__construct($message);
    }
}
