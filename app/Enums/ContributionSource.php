<?php

namespace App\Enums;

enum ContributionSource: string
{
    case Patrol = 'patrol';
    case Direct = 'direct';
    case Correction = 'correction';
}
