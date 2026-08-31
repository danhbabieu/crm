<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Active = 'ACTIVE';
    case Confirmed = 'CONFIRMED';
    case Cancelled = 'CANCELLED';
}
