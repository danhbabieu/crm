<?php

use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\LotController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductFieldPermissionController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\UserController;
use App\Services\IdleSessionClock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::post('/devices', [DeviceController::class, 'store']);
    Route::get('/devices/current', [DeviceController::class, 'current']);
});

Route::middleware(['web', 'auth', 'device.gate'])->group(function (): void {
    Route::get('/me', function (Request $request) {
        $user = $request->user()->load('role.permissions');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role?->key,
            'permissions' => $user->role?->permissions->pluck('key')->filter(fn($key)=>$user->hasPermission($key))->values() ?? [],
            'device' => $request->attributes->get('approved_device'),
        ]);
    });

    Route::get('/devices', [DeviceController::class, 'index'])
        ->middleware('permission:devices.approve');
    Route::post('/media', [MediaController::class, 'store'])
        ->middleware('permission:inventory.view');
    Route::get('/media/{media}', [MediaController::class, 'show']);
    Route::get('/lots', [LotController::class, 'index'])->middleware('permission:inventory.view');
    Route::get('/lots/{lot}', [LotController::class, 'show'])->middleware('permission:inventory.view');
    Route::post('/lots', [LotController::class, 'store'])->middleware('permission:inventory.view');
    Route::get('/products', [ProductController::class, 'index'])->middleware('permission:inventory.view');
    Route::get('/products/{product}', [ProductController::class, 'show'])->middleware('permission:inventory.view');
    Route::get('/inventory/technicians', [ProductController::class, 'technicians'])->middleware('permission:maintenance.manage');
    Route::get('/inventory/next-code', [ProductController::class, 'nextCode']);
    Route::post('/products/{product}/comments', [ProductController::class, 'comment'])->middleware('permission:inventory.view');
    Route::post('/products', [ProductController::class, 'store']);
    Route::patch('/products/{product}', [ProductController::class, 'update']);
    Route::post('/products/{product}/maintenance/body', [MaintenanceController::class, 'body'])->middleware('permission:maintenance.manage');
    Route::post('/products/{product}/maintenance/movement', [MaintenanceController::class, 'movement'])->middleware('permission:maintenance.manage');
    Route::post('/products/{product}/reserve', [ReservationController::class, 'store'])->middleware('permission:orders.manage');
    Route::delete('/products/{product}/reserve', [ReservationController::class, 'destroy'])->middleware('permission:orders.manage');
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.view');
    Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:customers.manage');
    Route::post('/customers/{customer}/addresses', [CustomerController::class, 'address'])->middleware('permission:customers.manage');
    Route::patch('/users/{user}/workflow-access', [UserController::class,'workflowAccess'])->middleware('permission:users.manage');
    Route::get('/order-board', [\App\Http\Controllers\Api\OrderBoardController::class, 'index'])->middleware('permission:delivery.view');
    Route::post('/order-board/{order}', [\App\Http\Controllers\Api\OrderBoardController::class, 'action'])->middleware('permission:delivery.view');
    Route::get('/cash-book', [\App\Http\Controllers\Api\CashBookController::class, 'index'])->middleware('permission:finance.manage');
    Route::post('/cash-book', [\App\Http\Controllers\Api\CashBookController::class, 'store'])->middleware('permission:finance.manage');
    Route::get('/orders', [OrderController::class, 'index'])->middleware('permission:orders.view');
    Route::post('/orders', [OrderController::class, 'store'])->middleware('permission:orders.manage');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('permission:orders.view');
    Route::post('/orders/{order}/sold', [OrderController::class, 'sold'])->middleware('permission:orders.manage');
    Route::post('/orders/{order}/seller', [OrderController::class, 'transferSeller'])->middleware('permission:orders.manage');
    Route::get('/finance/pending', [FinanceController::class, 'pending'])->middleware('permission:finance.view');
    Route::post('/orders/{order}/fund', [FinanceController::class, 'fund'])->middleware('permission:finance.manage');
    Route::post('/handovers', [FinanceController::class, 'handover'])->middleware('permission:finance.manage');
    Route::post('/handovers/{handover}/receive', [FinanceController::class, 'receive'])->middleware('permission:finance.approve');
    Route::post('/orders/{order}/delivery', [DeliveryController::class, 'store'])->middleware('permission:orders.manage');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->middleware('permission:delivery.view');
    Route::post('/deliveries/{delivery}/transition', [DeliveryController::class, 'transition'])->middleware('permission:delivery.manage');
    Route::post('/products/{product}/relist', [ReturnController::class, 'relist'])->middleware('permission:inventory.view');
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('permission:notifications.view');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->middleware('permission:notifications.view');
    Route::get('/push/public-key', [NotificationController::class, 'pushConfig'])->middleware('permission:notifications.view');
    Route::post('/push-subscriptions/status', [PushSubscriptionController::class, 'status'])->middleware('permission:notifications.view');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('permission:notifications.view');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('permission:notifications.view');
    Route::post('/devices/{approvedDevice}/approve', [DeviceController::class, 'approve'])
        ->middleware('permission:devices.approve');
    Route::post('/devices/{approvedDevice}/restore', [DeviceController::class, 'restore'])
        ->middleware('permission:devices.approve');
    Route::patch('/users/{user}/phone', [UserController::class, 'updatePhone'])
        ->middleware('permission:users.manage');
    Route::post('/devices/{approvedDevice}/revoke', [DeviceController::class, 'revoke'])
        ->middleware('permission:devices.revoke');

    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.manage');
    Route::get('/product-field-permissions', [ProductFieldPermissionController::class, 'index'])
        ->middleware('permission:users.manage');
    Route::put('/roles/{role}/product-field-permissions', [ProductFieldPermissionController::class, 'update'])
        ->middleware('permission:users.manage');
    Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])
        ->middleware('permission:users.manage');
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])
        ->middleware('permission:users.manage');
});

Route::middleware(['web', 'auth'])->prefix('session')->group(function (): void {
    Route::get('/status', function (Request $request) {
        $id = $request->session()->get('idle_session_id');

        return response()->json(['id' => $id, 'remaining_ms' => IdleSessionClock::remaining($id)])
            ->header('Cache-Control', 'no-store');
    });

    Route::post('/activity', function (Request $request) {
        $data = $request->validate(['age_ms' => ['sometimes', 'integer', 'min:0', 'max:300000']]);
        $id = $request->session()->get('idle_session_id');
        abort_if($request->hasHeader('X-Idle-Session') && $request->header('X-Idle-Session') !== $id, 401);
        IdleSessionClock::recordActivity($id, (int) ($data['age_ms'] ?? 0));
        $remaining = IdleSessionClock::remaining($id);
        abort_if($remaining === 0, 401);

        return response()->json(['id' => $id, 'remaining_ms' => $remaining])->header('Cache-Control', 'no-store');
    });
});

Route::middleware(['web','auth','device.gate'])->group(function () {
    require __DIR__.'/inventory-work.php';
    $cash=\App\Http\Controllers\Api\CashOperationsController::class;
    Route::get('/cash-custody',[$cash,'custody']);
    Route::post('/cash-handovers',[$cash,'handover']);
    Route::post('/cash-handovers/{handover}/cancel',[$cash,'cancelHandover']);
    Route::post('/cash-counts',[$cash,'count']);
    Route::get('/operations/status', function (Request $request) {
        abort_unless($request->user()->isOwner(),403);
        $last = \Illuminate\Support\Facades\DB::table('workflow_job_runs')->where('job','expire_holds')->value('completed_at');
        return response()->json([
            'last_run'=>$last ? \Illuminate\Support\Carbon::parse($last)->toISOString() : null,
            'overdue'=>\App\Models\Reservation::where('is_active',true)->where('expires_at','<=',now())->count(),
            'version'=>is_readable(base_path('RELEASE_ID')) ? trim(file_get_contents(base_path('RELEASE_ID'))) : null,
        ])->header('Cache-Control','no-store');
    });
});
