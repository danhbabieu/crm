<?php

use App\Http\Controllers\FirstOwnerPasskeyController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('throttle:10,1')->prefix('passkeys/first-owner')->group(function (): void {
    Route::get('/options', [FirstOwnerPasskeyController::class, 'options']);
    Route::post('/', [FirstOwnerPasskeyController::class, 'store']);
});

Route::post('/passkeys/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->noContent();
})->middleware('auth');
