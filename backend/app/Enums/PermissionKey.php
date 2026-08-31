<?php

namespace App\Enums;

enum PermissionKey: string
{
    case InventoryView = 'inventory.view';
    case DevicesApprove = 'devices.approve';
    case DevicesRevoke = 'devices.revoke';
    case UsersManage = 'users.manage';
    case AuditView = 'audit.view';
}
