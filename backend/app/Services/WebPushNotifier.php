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
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.subject'),
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);

            $subscriptions = PushSubscription::query()->where('user_id', $notification->user_id)->get();
            foreach ($subscriptions as $stored) {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $stored->endpoint,
                        'publicKey' => $stored->public_key,
                        'authToken' => $stored->auth_token,
                        'contentEncoding' => $stored->content_encoding,
                    ]),
                    $this->payload($notification),
                    ['TTL' => 300, 'urgency' => 'normal'],
                );
            }

            foreach ($webPush->flush() as $report) {
                if (! $report->isSuccess()) {
                    Log::warning('Web Push delivery failed', [
                        'notification_id' => $notification->id,
                        'endpoint' => $report->getEndpoint(),
                        'reason' => $report->getReason(),
                    ]);
                }
            }
        } catch (Throwable $exception) {
            Log::error('Web Push delivery error', [
                'notification_id' => $notification->id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function payload(Notification $notification): string
    {
        return json_encode([
            'title' => 'CRM có cập nhật mới',
            'body' => 'Mở CRM để xem chi tiết.',
            'type' => $notification->type,
            'target_type' => $notification->target_type,
            'target_id' => $notification->target_id,
            'notification_id' => $notification->id,
        ], JSON_THROW_ON_ERROR);
    }
}
