<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Treasurer = 'treasurer';
    case SuperAdmin = 'super_admin';
}
