<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceEvent;
use App\Models\Product;
use App\Services\MaintenanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaintenanceController extends Controller
{
    public function __construct(private readonly MaintenanceService $service) {}

    public function body(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $result = $this->service->completeBodySpa($product, $request->user(), $validated['image'], $validated['assignee_id'] ?? null);

        return response()->json(['data' => $this->payload($result)]);
    }

    public function movement(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $result = $this->service->completeMovement($product, $request->user(), $validated['notes'] ?? null, $validated['assignee_id'] ?? null);

        return response()->json(['data' => $this->payload($result)]);
    }

    /** @param array{product: Product, event: MaintenanceEvent} $result */
    private function payload(array $result): array
    {
        return [
            'product' => [
                'id' => $result['product']->id,
                'status' => $result['product']->status?->value,
                'body_status' => $result['product']->body_status,
                'movement_status' => $result['product']->movement_status,
            ],
            'event' => [
                'id' => $result['event']->id,
                'type' => $result['event']->type,
                'from_status' => $result['event']->from_status,
                'to_status' => $result['event']->to_status,
                'actor_id' => $result['event']->actor_id,
                'assignee_id' => $result['event']->assignee_id,
                'media_id' => $result['event']->media_id,
            ],
        ];
    }
}
