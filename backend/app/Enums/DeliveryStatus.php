<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case WaitingPack = 'WAITING_PACK';
    case Packed = 'PACKED';
    case HandedToInternalDelivery = 'HANDED_TO_INTERNAL_DELIVERY';
    case HandedToCarrier = 'HANDED_TO_CARRIER';
    case InTransit = 'IN_TRANSIT';
    case Delivered = 'DELIVERED';
    case Failed = 'FAILED';
    case Returning = 'RETURNING';
    case Returned = 'RETURNED';
}
