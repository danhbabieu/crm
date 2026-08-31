<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['endpoint' => ['required', 'url', 'max:2000'], 'public_key' => ['required', 'string', 'max:500'], 'auth_token' => ['required', 'string', 'max:500'], 'content_encoding' => ['nullable', 'string', 'max:40']]);
        $subscription = PushSubscription::query()->updateOrCreate(['endpoint' => $validated['endpoint']], ['user_id' => $request->user()->id, 'public_key' => $validated['public_key'], 'auth_token' => $validated['auth_token'], 'content_encoding' => $validated['content_encoding'] ?? 'aes128gcm']);

        return response()->json(['data' => ['id' => $subscription->id, 'endpoint' => $subscription->endpoint]], $subscription->wasRecentlyCreated ? 201 : 200);
    }
}
