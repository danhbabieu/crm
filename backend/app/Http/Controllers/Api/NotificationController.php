<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function pushConfig(): JsonResponse
    {
        return response()->json([
            'data' => [
                'enabled' => (bool) config('webpush.enabled') && filled(config('webpush.public_key')),
                'public_key' => config('webpush.public_key'),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $notifications = Notification::query()->where('user_id', $request->user()->id)->latest('created_at')->limit(50)->get();

        return response()->json(['data' => $notifications, 'unread_count' => $notifications->whereNull('read_at')->count()]);
    }

    public function read(Request $request, Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->update(['read_at' => now()]);

        return response()->json(['data' => ['id' => $notification->id, 'read_at' => $notification->read_at?->toISOString()]]);
    }
}
