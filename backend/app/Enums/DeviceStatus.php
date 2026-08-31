<?php

namespace App\Enums;

enum DeviceStatus: string
{
    case Pending = 'PENDING';
    case Active = 'ACTIVE';
    case Revoked = 'REVOKED';
}
