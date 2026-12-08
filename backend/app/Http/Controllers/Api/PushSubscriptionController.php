<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    private function current(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $input = $request->validate(['endpoint' => ['required', 'url', 'max:2000']]);

        return PushSubscription::query()->where('user_id', $request->user()->id)
            ->where('endpoint', $input['endpoint']);
    }

    public function status(Request $request): JsonResponse
    {
        $deviceId=$request->attributes->get('approved_device')->id;
        $query=$this->current($request);
        (clone $query)->whereNull('approved_device_id')->update(['approved_device_id'=>$deviceId]);
        return response()->json(['enabled' => $query->where('approved_device_id',$deviceId)->exists()])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->current($request)->delete();

        return response()->json(['enabled' => false]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['endpoint' => ['required', 'url', 'max:2000'], 'public_key' => ['required', 'string', 'max:500'], 'auth_token' => ['required', 'string', 'max:500'], 'content_encoding' => ['nullable', 'string', 'max:40']]);
        $subscription=PushSubscription::updateOrCreate(['endpoint'=>$validated['endpoint']],[
            'approved_device_id'=>$request->attributes->get('approved_device')->id,'user_id'=>$request->user()->id,
            'public_key'=>$validated['public_key'],'auth_token'=>$validated['auth_token'],'content_encoding'=>$validated['content_encoding']??'aes128gcm',
        ]);
        return response()->json(['data' => ['id' => $subscription->id, 'endpoint' => $subscription->endpoint]], $subscription->wasRecentlyCreated ? 201 : 200);
    }
}
