<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Confirmed = 'CONFIRMED';
    case Sold = 'SOLD';
    case Returned = 'RETURNED';
    case Cancelled = 'CANCELLED';
    case InFund = 'IN_FUND';
    case OwnerReceived = 'OWNER_RECEIVED';
}
