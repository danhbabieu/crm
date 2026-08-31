<?php

namespace App\Enums;

enum RoleKey: string
{
    case Owner = 'OWNER';
    case Accountant = 'ACCOUNTANT';
    case Seller = 'SELLER';
    case Delivery = 'DELIVERY';
}
