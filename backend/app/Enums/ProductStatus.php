<?php

namespace App\Enums;

enum ProductStatus: string
{
    case Available = 'AVAILABLE';
    case Reserved = 'RESERVED';
    case Confirmed = 'CONFIRMED';
    case Sold = 'SOLD';
    case Stopped = 'STOPPED';
    case Returned = 'RETURNED';
}
