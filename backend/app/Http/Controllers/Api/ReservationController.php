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
        $reservation = $this->service->reserve($product, $request->user());

        return response()->json(['data' => [
            'id' => $reservation->id,
            'product' => ['id' => $reservation->product->id, 'status' => $reservation->product->status->value],
            'user_id' => $reservation->user_id,
        ]], 201);
    }
}
