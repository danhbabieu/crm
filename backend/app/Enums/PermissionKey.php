<?php

namespace App\Enums;

enum PermissionKey: string
{
    case InventoryView = 'inventory.view';
    case InventoryManage = 'inventory.manage';
    case PurchasePriceView = 'pricing.purchase.view';
    case PurchasePriceWrite = 'pricing.purchase.write';
    case CollectionPriceView = 'pricing.collection.view';
    case CollectionPriceWrite = 'pricing.collection.write';
    case MaintenanceManage = 'maintenance.manage';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case OrdersView = 'orders.view';
    case OrdersManage = 'orders.manage';
    case DeliveryView = 'delivery.view';
    case DeliveryManage = 'delivery.manage';
    case FinanceView = 'finance.view';
    case FinanceManage = 'finance.manage';
    case FinanceApprove = 'finance.approve';
    case NotificationsView = 'notifications.view';
    case DevicesApprove = 'devices.approve';
    case DevicesRevoke = 'devices.revoke';
    case UsersManage = 'users.manage';
    case AuditView = 'audit.view';
}
