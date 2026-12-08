<?php

use App\Http\Controllers\Api\InventoryWorkController;
use Illuminate\Support\Facades\Route;

Route::get('/inventory/maintenance-payouts', [InventoryWorkController::class, 'technicians']);
Route::post('/inventory/maintenance-payouts', [InventoryWorkController::class, 'pay']);
Route::get('/inventory/lot-results', [InventoryWorkController::class, 'lots']);

Route::patch('/products/{product}/location', [\App\Http\Controllers\Api\ProductController::class, 'location'])->middleware('permission:inventory.view');
