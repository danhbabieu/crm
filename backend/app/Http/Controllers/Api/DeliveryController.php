<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Order;
use App\Services\DeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    public function __construct(private readonly DeliveryService $service) {}

    public function store(Request $request, Order $order): JsonResponse
    {
        $delivery = $this->service->create($order, $request->user(), $request->validate([
            'method' => ['required', Rule::in(['INTERNAL', 'CARRIER'])],
            'carrier_name' => ['nullable', 'string', 'max:120'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'cod_amount' => ['nullable', 'integer', 'min:0'],
        ]));

        return response()->json(['data' => $this->payload($delivery)], 201);
    }

    public function show(Request $request, Delivery $delivery): JsonResponse
    {
        abort_unless($this->service->canView($delivery, $request->user()), 404);

        return response()->json(['data' => $this->payload($delivery->load('order'))]);
    }

    public function transition(Request $request, Delivery $delivery): JsonResponse
    {
        $validated = $request->validate(['status' => [Rule::enum(DeliveryStatus::class)]]);

        return response()->json(['data' => $this->payload($this->service->transition($delivery, $request->user(), DeliveryStatus::from($validated['status'])))]);
    }

    /** @return array<string, mixed> */
    private function payload(Delivery $delivery): array
    {
        return ['id' => $delivery->id, 'order_id' => $delivery->order_id, 'assigned_to_id' => $delivery->assigned_to_id, 'method' => $delivery->method, 'carrier_name' => $delivery->carrier_name, 'status' => $delivery->status->value, 'cod_amount' => $delivery->cod_amount, 'delivered_at' => $delivery->delivered_at?->toISOString()];
    }
}
