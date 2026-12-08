<?php

namespace App\Http\Controllers;

use App\Enums\DeviceStatus;
use App\Models\MemberEnrollment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DeviceAdmission;
use App\Services\DeviceApprovalService;
use App\Services\PhoneNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialCreationOptions;

class MemberEnrollmentController extends Controller
{
    private const COOKIE = 'crm_member_request';

    public function __construct(
        private readonly PhoneNormalizer $phones,
        private readonly DeviceAdmission $admission,
        private readonly AuditLogger $audit,
    ) {}

    private function phone(Request $request): string
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32', 'regex:/^[+\d\s().-]+$/']]);
        try {
            return $this->phones->normalize($data['phone']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }
    }

    public function lookup(Request $request): JsonResponse
    {
        abort_unless($this->admission->isOpen(), 404);
        $phone = $this->phone($request);
        $user = User::where('phone', $phone)->where('is_active', true)->first();
        if ($user?->isOwner()) {
            $user = null;
        }
        $request->session()->put('enrollment.lookup', ['phone' => $phone, 'id' => $user?->id]);

        return $this->json(['match' => $user ? Str::of($user->name)->squish()->explode(' ')->last() : null]);
    }

    public function submit(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $lookup = $request->session()->get('enrollment.lookup');
        abort_unless(is_array($lookup) && $lookup['phone'] === $phone, 422, 'Hãy kiểm tra số điện thoại trước.');
        $token = Str::random(64);
        $entry = DB::transaction(function () use ($request, $phone, $lookup, $token): MemberEnrollment {
            abort_unless($this->admission->isOpen(lock: true), 404);
            $user = User::where('phone', $phone)->lockForUpdate()->first();
            abort_if($user && (! $user->is_active || $user->isOwner()), 422, 'Không thể gửi yêu cầu cho số này.');
            abort_unless($lookup['id'] === $user?->id, 409, 'Thông tin đã thay đổi. Hãy kiểm tra lại.');
            $data = $request->validate($user
                ? ['confirmed' => 'accepted', 'name' => 'prohibited']
                : ['name' => 'required|string|max:100']);
            $device = $request->validate(['device_name' => ['sometimes', 'required', 'string', 'max:120']]);
            $previous = $this->current($request, true);
            abort_if($previous && ! $previous->expires_at->isPast() && in_array($previous->status, ['pending', 'approved'], true),
                409, 'Máy này đang có yêu cầu. Hãy kiểm tra trạng thái.');
            if ($user) {
                app(DeviceApprovalService::class)->assertNoOtherPendingRequest($user);
            }
            $activeRequest = MemberEnrollment::query()->where('phone', $phone)
                ->whereIn('status', ['pending', 'approved'])->where('expires_at', '>', now())
                ->lockForUpdate()->exists();
            abort_if($activeRequest, 409, 'Số điện thoại này đang có yêu cầu trên trình duyệt khác. Hãy tiếp tục bằng trình duyệt đã đăng ký.');
            $entry = MemberEnrollment::create([
                'phone' => $phone, 'name' => $user?->name ?? $data['name'], 'user_id' => $user?->id,
                'device_name' => $device['device_name'] ?? 'Trình duyệt mới',
                'token_hash' => hash('sha256', $token), 'confirmation_code' => strtoupper(bin2hex(random_bytes(4))),
                'status' => 'pending', 'expires_at' => now()->addDay(),
            ]);
            $this->audit->record(null, 'enrollment.requested', 'member_enrollment', $entry->id);

            return $entry;
        });
        $request->session()->forget('enrollment.lookup');

        return $this->json($this->publicStatus($entry), 201)
            ->cookie(self::COOKIE, $token, 1440, '/enrollment', null, $request->isSecure() || app()->isProduction(), true, false, 'strict');
    }

    public function status(Request $request): JsonResponse
    {
        abort_unless($this->admission->isOpen(), 404);

        return $this->json($this->publicStatus($this->current($request)));
    }

    private function current(Request $request, bool $lock = false): ?MemberEnrollment
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || $token === '') {
            return null;
        }
        $query = MemberEnrollment::where('token_hash', hash('sha256', $token));

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function publicStatus(?MemberEnrollment $entry): array
    {
        return [
            'status' => $entry === null ? 'none' : ($entry->expires_at->isPast() ? 'expired' : $entry->status),
            'code' => $entry?->confirmation_code,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $entries = MemberEnrollment::whereIn('status', ['pending', 'approved'])->where('expires_at', '>', now())
            ->oldest()->get(['id', 'phone', 'name', 'device_name', 'confirmation_code', 'user_id', 'status']);

        return $this->json(['data' => $entries, 'unlinked' => User::whereNull('phone')->where('is_active', true)
            ->whereDoesntHave('role', fn ($query) => $query->where('key', 'OWNER'))
            ->orderBy('name')->get(['id', 'name', 'email'])]);
    }

    public function approve(Request $request, int $enrollment): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'identity' => 'required|in:existing,new', 'user_id' => 'required_if:identity,existing|prohibited_if:identity,new|integer',
            'expected_device_id' => 'present|nullable|integer',
        ]);
        try {
            DB::transaction(function () use ($enrollment, $request, $data): void {
                abort_unless($this->admission->isOpen(lock: true), 409, 'Cổng tiếp nhận đang đóng.');
                $entry = $this->reviewable($enrollment, ['pending']);
                $matched = User::where('phone', $entry->phone)->lockForUpdate()->first();
                if ($data['identity'] === 'existing') {
                    $user = User::lockForUpdate()->findOrFail($data['user_id']);
                    abort_unless($user->is_active && ! $user->isOwner() && (! $entry->user_id || $user->id === $entry->user_id)
                        && (! $matched || $matched->is($user)) && ($user->phone === null || $user->phone === $entry->phone),
                        409, 'Tài khoản hoặc số điện thoại đã thay đổi.');
                    $user->forceFill(['phone' => $entry->phone])->save();
                } else {
                    abort_if($entry->user_id || $matched, 409, 'Số này đã thuộc về một thành viên.');
                    $user = new User(['name' => $entry->name, 'email' => Str::uuid().'@members.invalid',
                        'password' => Str::random(64), 'is_active' => true]);
                    $user->forceFill(['phone' => $entry->phone])->save();
                }
                app(DeviceApprovalService::class)->assertNoOtherPendingRequest($user, null, $entry->id);
                app(DeviceApprovalService::class)->checkReplacement($user, $data['expected_device_id']);
                $entry->update([
                    'expected_device_id' => $data['expected_device_id'],
                    'approved_by' => $request->user()->id,
                    'user_id' => $user->id,
                    'status' => 'approved',
                ]);
                $this->rejectCompeting($entry);
                $this->audit->record($request->user(), 'enrollment.approved', 'member_enrollment', $entry->id,
                    ['user_id' => $user->id, 'identity' => $data['identity']]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Số điện thoại vừa được liên kết. Hãy tải lại.');
        }

        return $this->json(['status' => 'approved']);
    }

    private function rejectCompeting(MemberEnrollment $entry): void
    {
        MemberEnrollment::whereKeyNot($entry->id)->whereIn('status', ['pending', 'approved'])
            ->where(function ($query) use ($entry): void {
                $query->where('user_id', $entry->user_id)->orWhere('phone', $entry->phone);
            })->update(['status' => 'rejected']);
    }

    private function reviewable(int $id, array $statuses): MemberEnrollment
    {
        $entry = MemberEnrollment::lockForUpdate()->findOrFail($id);
        abort_unless(in_array($entry->status, $statuses, true) && $entry->expires_at->isFuture(), 409, 'Yêu cầu đã được xử lý hoặc hết hạn.');

        return $entry;
    }

    public function reject(Request $request, int $enrollment): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        DB::transaction(function () use ($enrollment, $request): void {
            $entry = $this->reviewable($enrollment, ['pending', 'approved']);
            $entry->update(['status' => 'rejected']);
            $this->audit->record($request->user(), 'enrollment.rejected', 'member_enrollment', $entry->id);
        });

        return $this->json(['status' => 'rejected']);
    }

    /** @return array{MemberEnrollment,User,User} */
    private function approved(Request $request): array
    {
        abort_unless($this->admission->isOpen(lock: true), 404);
        $entry = $this->current($request, true);
        abort_unless($entry, 403);
        abort_if($entry->status === 'rejected', 409, 'Yêu cầu này đã bị hủy vì tài khoản đã xử lý một yêu cầu thiết bị khác. Hãy tải lại trạng thái.');
        abort_unless($entry->status === 'approved' && $entry->expires_at->isFuture(), 403);
        $user = User::lockForUpdate()->findOrFail($entry->user_id);
        $owner = User::lockForUpdate()->findOrFail($entry->approved_by);
        abort_unless($owner->is_active && $owner->isOwner() && $user->is_active && ! $user->isOwner() && $user->phone === $entry->phone, 403);
        app(DeviceApprovalService::class)->checkReplacement($user, $entry->expected_device_id);

        return [$entry, $user, $owner];
    }

    public function options(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        return DB::transaction(function () use ($request, $generate): JsonResponse {
            [$entry, $user] = $this->approved($request);
            $options = $generate($user);
            $options->excludeCredentials = [];
            $options->authenticatorSelection->authenticatorAttachment = AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_PLATFORM;
            $request->session()->put('enrollment.ceremony', ['id' => $entry->id, 'options' => WebAuthn::toJson($options),
                'expires' => now()->addMinutes(3)->timestamp]);

            return $this->json(['options' => WebAuthn::toBrowserArray($options)]);
        });
    }

    public function complete(PasskeyRegistrationRequest $request, StorePasskey $store, DeviceApprovalService $devices): JsonResponse
    {
        $ceremony = $request->session()->pull('enrollment.ceremony');
        $device = DB::transaction(function () use ($request, $store, $devices, $ceremony) {
            [$entry, $user, $owner] = $this->approved($request);
            abort_unless(is_array($ceremony) && $ceremony['id'] === $entry->id && $ceremony['expires'] >= now()->timestamp,
                422, 'Phiên đăng ký đã hết hạn.');
            $options = WebAuthn::fromJson($ceremony['options'], PublicKeyCredentialCreationOptions::class);
            $store($user, 'Passkey thành viên', $request->credential(), $options);
            $device = $user->approvedDevices()->create(['name' => $entry->device_name, 'platform' => 'web', 'status' => DeviceStatus::Pending]);
            $device = $devices->approve($device, $owner);
            $entry->update(['status' => 'completed']);
            $this->rejectCompeting($entry);
            $this->audit->record($user, 'enrollment.completed', 'member_enrollment', $entry->id, ['device_id' => $device->id]);

            return $device;
        });
        $this->admission->remember($device);

        return $this->json(['id' => (string) $device->id, 'device_id' => $device->id, 'name' => $device->name], 201)
            ->withoutCookie(self::COOKIE, '/enrollment');
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store');
    }
}
