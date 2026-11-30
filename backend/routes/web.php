<?php

use App\Http\Controllers\FirstOwnerPasskeyController;
use App\Http\Controllers\OwnerRecoveryController;
use App\Services\DeviceAdmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => DeviceAdmission::shell());
Route::get('/index.html', fn () => DeviceAdmission::shell());

require __DIR__.'/admission.php';

Route::middleware('throttle:10,1,first-owner.')->prefix('passkeys/first-owner')->group(function (): void {
    Route::get('/options', [FirstOwnerPasskeyController::class, 'options']);
    Route::post('/', [FirstOwnerPasskeyController::class, 'store']);
});

Route::post('/passkeys/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->noContent();
})->middleware('auth');
require __DIR__.'/enrollment.php';

Route::prefix('restore-owner/{locator}')->where(['locator' => '[a-f0-9]{32}'])->middleware('throttle:10,1,restore-owner.')->controller(OwnerRecoveryController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/existing/options', 'existingOptions');
    Route::post('/existing', 'keepExisting');
    Route::get('/options', 'options');
    Route::post('/', 'store');
});

Route::fallback(fn () => response('', 404));
