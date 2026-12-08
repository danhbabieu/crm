<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushNotifier
{
    public function send(Notification $notification): void
    {
        $publicKey = config('webpush.public_key');
        $privateKey = config('webpush.private_key');

        if (! config('webpush.enabled') || ! is_string($publicKey) || $publicKey === '' || ! is_string($privateKey) || $privateKey === '') {
            return;
        }

        try {
            $query=PushSubscription::where('user_id',$notification->user_id)->whereHas('user',fn($q)=>$q->where('is_active',true));
            $query->whereIn('approved_device_id',\Illuminate\Support\Facades\DB::table('approved_devices')
                ->where('status','ACTIVE')->where('user_id',$notification->user_id)->select('id'));
            $subscriptions=$query->get();
            if ($subscriptions->isEmpty()) return;
            $payload=$this->payload($notification);
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.subject'),
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);

            $webPush->setReuseVAPIDHeaders(true);
            foreach ($subscriptions as $stored) {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $stored->endpoint,
                        'publicKey' => $stored->public_key,
                        'authToken' => $stored->auth_token,
                        'contentEncoding' => $stored->content_encoding,
                    ]),
                    $payload,
                    ['TTL' => 300, 'urgency' => 'normal'],
                );
            }

            foreach ($webPush->flush() as $report) {
                if (! $report->isSuccess()) {
                    if ($report->isSubscriptionExpired()) {
                        $stored=$subscriptions->firstWhere('endpoint',$report->getEndpoint());
                        if ($stored) PushSubscription::whereKey($stored->id)->where('public_key',$stored->public_key)->where('updated_at',$stored->updated_at)->delete();
                        continue;
                    }
                    Log::warning('Web Push delivery failed', [
                        'notification_id' => $notification->id,
                        'status' => $report->getResponse()?->getStatusCode(),
                    ]);
                }
            }
        } catch (Throwable $exception) {
            Log::error('Web Push delivery error', [
                'notification_id' => $notification->id,
                'exception' => $exception::class,
            ]);
        }
    }

    public function payload(Notification $notification): string
    {
        $push = is_array($notification->data) && is_array($notification->data['push'] ?? null)
            ? $notification->data['push']
            : [];

        return json_encode([
            'title' => is_string($push['title'] ?? null) ? $push['title'] : 'CRM có cập nhật mới',
            'body' => is_string($push['body'] ?? null) ? $push['body'] : 'Mở CRM để xem chi tiết.',
            'type' => $notification->type,
            'target_type' => $notification->target_type,
            'target_id' => $notification->target_id,
            'notification_id' => $notification->id,
        ], JSON_THROW_ON_ERROR);
    }
}
