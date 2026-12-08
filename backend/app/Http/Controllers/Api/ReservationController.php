<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $service) {}

    public function store(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate(['days'=>'sometimes|integer|between:1,7','seller_id'=>'sometimes|integer|min:1']);
        $reservation = $this->service->reserve($product,$request->user(),(int)($data['days'] ?? 1),isset($data['seller_id']) ? (int)$data['seller_id'] : null);


        return response()->json(['data' => [
            'id' => $reservation->id,
            'product' => ['id' => $reservation->product->id, 'status' => $reservation->product->status->value],
            'user_id' => $reservation->user_id, 'holder'=>$reservation->user->only('id','name'),
            'expires_at' => $reservation->expires_at?->toISOString(),
        ]], 201);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $this->service->release($product, $request->user());

        return response()->json(['data' => ['product' => ['id' => $product->id, 'status' => 'AVAILABLE']]]);
    }
}
