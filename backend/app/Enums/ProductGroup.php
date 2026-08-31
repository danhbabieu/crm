<?php

namespace App\Enums;

enum ProductGroup: string
{
    case WallClock = 'WALL_CLOCK';
    case BullhornClock = 'BULLHORN_CLOCK';
    case Other = 'OTHER';
}
