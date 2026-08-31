<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OwnerHandover;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    public function __construct(private readonly FinanceService $service) {}

    public function pending(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service->pending($request->user())]);
    }

    public function fund(Request $request, Order $order): JsonResponse
    {
        return response()->json(['data' => $this->service->fund($order, $request->user())], 201);
    }

    public function handover(Request $request): JsonResponse
    {
        $validated = $request->validate(['order_ids' => ['required', 'array', 'min:1'], 'order_ids.*' => ['required', 'integer', 'distinct']]);
        $handover = $this->service->createHandover($request->user(), $validated['order_ids']);

        return response()->json(['data' => ['id' => $handover->id, 'status' => $handover->status, 'total_amount' => $handover->total_amount, 'item_count' => $handover->items->count()]], 201);
    }

    public function receive(Request $request, OwnerHandover $handover): JsonResponse
    {
        $handover = $this->service->receiveHandover($handover, $request->user());

        return response()->json(['data' => ['id' => $handover->id, 'status' => $handover->status, 'total_amount' => $handover->total_amount]]);
    }
}
