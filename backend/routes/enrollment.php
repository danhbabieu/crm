<?php

use App\Http\Controllers\MemberEnrollmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('enrollment')->controller(MemberEnrollmentController::class)->group(function (): void {
    Route::get('status', 'status')->middleware('throttle:30,1,enrollment-status.');
    Route::middleware('throttle:8,1,enrollment-request.')->group(function (): void {
        Route::post('lookup', 'lookup');
        Route::post('/', 'submit');
        Route::get('options', 'options');
        Route::post('passkey', 'complete');
    });
});

Route::prefix('api/enrollment')->middleware(['auth', 'device.gate', 'permission:devices.approve'])
    ->controller(MemberEnrollmentController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('{enrollment}/approve', 'approve');
        Route::post('{enrollment}/reject', 'reject');
    });
