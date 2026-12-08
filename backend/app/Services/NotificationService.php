<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    public function __construct(private readonly WebPushNotifier $webPush) {}

    /** @param array<string, mixed> $data */
    public function create(User $user, string $type, string $title, string $body, string $targetType, string $targetId, array $data = []): Notification
    {
        $notification = Notification::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'type' => $type, 'title' => $title, 'body' => $body, 'target_type' => $targetType, 'target_id' => $targetId, 'data' => $data, 'created_at' => now()]);
        DB::afterCommit(fn () => $this->webPush->send($notification));

        return $notification;
    }
}
