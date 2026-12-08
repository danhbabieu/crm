<?php

namespace App\Http\Controllers;

use App\Enums\DeviceStatus;
use App\Models\User;
use App\Services\DeviceAdmission;
use App\Services\DeviceApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Support\WebAuthn;

class FirstOwnerPasskeyController extends Controller
{
    private function owner(Request $request): User
    {
        $invite = Cache::get('first-owner-invite');
        abort_unless(is_array($invite) && hash_equals($invite['hash'], hash('sha256', (string) $request->header('X-Enrollment'))), 403);
        $owner = User::query()->lockForUpdate()->findOrFail($invite['user_id']);
        abort_unless($owner->is_active && $owner->isOwner() && ! $owner->passkeys()->exists() && ! $owner->approvedDevices()->exists(), 403);

        return $owner;
    }

    public function options(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        $options = $generate($this->owner($request));
        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)])->header('Cache-Control', 'no-store');
    }

    public function store(PasskeyRegistrationRequest $request, StorePasskey $store, DeviceApprovalService $devices): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $store, $devices) {
            abort_unless(DeviceAdmission::isOpen(lock: true), 404);
            $owner = $this->owner($request);
            $key = $store($owner, 'iPhone của Người làm thuê', $request->credential(), $request->registrationOptions());
            $device = $owner->approvedDevices()->create(['name' => 'iPhone của Người làm thuê', 'platform' => 'ios', 'status' => DeviceStatus::Pending]);
            $device = $devices->approve($device, $owner);

            return [$key, $device];
        });
        [$key, $device] = $result;
        DeviceAdmission::remember($device);
        Cache::forget('first-owner-invite');

        return response()->json(['id' => $key->getKey(), 'name' => $key->name, 'device_id' => $device->getKey()], 201)->header('Cache-Control', 'no-store');
    }
}
