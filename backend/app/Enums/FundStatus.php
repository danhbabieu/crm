<?php

namespace App\Enums;

enum FundStatus: string
{
    case InFund = 'IN_FUND';
    case OwnerReceived = 'OWNER_RECEIVED';
}
