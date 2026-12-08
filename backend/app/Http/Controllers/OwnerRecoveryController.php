<?php

namespace App\Http\Controllers;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DeviceAdmission;
use App\Services\DeviceApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredentialRequestOptions;

class OwnerRecoveryController extends Controller
{
    public function show(string $locator): Response
    {
        $this->ticket($locator);

        return DeviceAdmission::shell()->header('Referrer-Policy', 'no-referrer');
    }

    private function ticket(string $locator): object
    {
        $ticket = DB::table('owner_recovery_tickets')->where('locator', $locator)->where('expires_at', '>', now())->first();
        abort_unless($ticket, 404);

        return $ticket;
    }

    private function owner(Request $request, string $locator): User
    {
        $ticket = $this->ticket($locator);
        $owner = User::query()->lockForUpdate()->findOrFail($ticket->user_id);
        $ticket = DB::table('owner_recovery_tickets')->where('user_id', $owner->id)->lockForUpdate()->first();
        abort_unless($ticket && $ticket->locator === $locator && now()->lt($ticket->expires_at)
            && $owner->isOwner() && $owner->is_active
            && hash_equals($ticket->secret_hash, hash('sha256', (string) $request->header('X-Enrollment'))), 404);

        return $owner;
    }

    private function existingDevice(User $owner, Request $request): ApprovedDevice
    {
        return $owner->approvedDevices()->whereKey((int) $request->header('X-Device-Id'))
            ->where('status', DeviceStatus::Active)->lockForUpdate()->firstOrFail();
    }

    public function existingOptions(Request $request, string $locator, GenerateVerificationOptions $generate): JsonResponse
    {
        return DB::transaction(function () use ($request, $locator, $generate) {
            $owner = $this->owner($request, $locator);
            $device = $this->existingDevice($owner, $request);
            $options = $generate($owner);
            $request->session()->put("owner_binding.{$locator}.{$device->id}", WebAuthn::toJson($options));

            return response()->json(['options' => WebAuthn::toBrowserArray($options)])->header('Cache-Control', 'no-store');
        });
    }

    public function keepExisting(PasskeyVerificationRequest $request, string $locator, VerifyPasskey $verify, AuditLogger $audit): JsonResponse
    {
        $device = DB::transaction(function () use ($request, $locator, $verify, $audit) {
            $owner = $this->owner($request, $locator);
            $device = $this->existingDevice($owner, $request);
            $serialized = $request->session()->pull("owner_binding.{$locator}.{$device->id}");
            abort_unless(is_string($serialized), 403);
            $verify($request->credential(), WebAuthn::fromJson($serialized, PublicKeyCredentialRequestOptions::class), $owner);
            DB::table('owner_recovery_tickets')->where('user_id', $owner->id)->delete();
            $audit->record($owner, 'owner.device_reconfirmed', 'approved_device', $device->id);

            return $device;
        });
        DeviceAdmission::remember($device);

        return response()->json(['device_id' => $device->id])->header('Cache-Control', 'no-store');
    }

    public function options(Request $request, string $locator, GenerateRegistrationOptions $generate): JsonResponse
    {
        $owner = DB::transaction(fn () => $this->owner($request, $locator));
        $options = $generate($owner);
        // The owner may be replacing a synchronized passkey using the same authenticator.
        $options->excludeCredentials = [];
        $request->session()->put('owner_recovery.'.$locator, WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)])->header('Cache-Control', 'no-store');
    }

    public function store(PasskeyRegistrationRequest $request, string $locator, StorePasskey $store, DeviceApprovalService $devices, AuditLogger $audit): JsonResponse
    {
        $device = DB::transaction(function () use ($request, $locator, $store, $devices, $audit) {
            $owner = $this->owner($request, $locator);
            $challenge = $request->session()->pull('owner_recovery.'.$locator);
            abort_unless(is_string($challenge), 403);
            $request->session()->put('passkey.registration_options', $challenge);
            $key = $store($owner, 'Máy khôi phục của Người làm thuê', $request->credential(), $request->registrationOptions());
            $device = $owner->approvedDevices()->create(['name' => 'Máy khôi phục của Người làm thuê', 'platform' => 'web', 'status' => DeviceStatus::Pending]);
            $device = $devices->approve($device, $owner);
            $owner->passkeys()->whereKeyNot($key->id)->delete();
            DB::table('owner_recovery_tickets')->where('user_id', $owner->id)->delete();
            DB::table('member_enrollments')->where('user_id', $owner->id)->whereIn('status', ['pending', 'approved'])->update(['status' => 'rejected']);
            $audit->record($owner, 'owner.recovered', 'approved_device', $device->id);

            return $device;
        });
        DeviceAdmission::remember($device);

        return response()->json(['device_id' => $device->id], 201)->header('Cache-Control', 'no-store');
    }
}
