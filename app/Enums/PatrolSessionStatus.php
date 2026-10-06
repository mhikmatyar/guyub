<?php

namespace App\Enums;

enum PatrolSessionStatus: string
{
    case Open = 'open';
    case Submitted = 'submitted';
    case Confirmed = 'confirmed';
    case NoSession = 'no_session';
}
