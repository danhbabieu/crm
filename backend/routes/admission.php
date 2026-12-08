<?php

use App\Services\AuditLogger;
use App\Services\DeviceAdmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'device.gate'])->group(function (): void {
    Route::get('/api/admission', function (Request $request) {
        abort_unless($request->user()->isOwner(), 403);

        return response()->json(['open' => DeviceAdmission::isOpen()])->header('Cache-Control', 'private, no-store');
    });
    Route::patch('/api/admission', function (Request $request, AuditLogger $audit) {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['open' => ['required', 'boolean']]);
        $open = $request->boolean('open');
        DB::transaction(function () use ($request, $audit, $open): void {
            if (DeviceAdmission::isOpen(lock: true) !== $open) {
                DB::table('device_admission_settings')->where('id', 1)->update(['open' => $open]);
                $audit->record($request->user(), 'admission.changed', 'device_admission_settings', 1, ['open' => $open]);
            }
        });

        return response()->json(['open' => $open])->header('Cache-Control', 'private, no-store');
    });
});

Route::post('/api/member-devices/{member}/cleanup', [\App\Http\Controllers\Api\DeviceEnrollmentInvitationController::class, 'cleanup'])
    ->middleware(['auth','device.gate','permission:devices.revoke']);
