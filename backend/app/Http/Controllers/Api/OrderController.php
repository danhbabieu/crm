<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = Order::query()->with(['items', 'seller', 'customer']);
        if (! $request->user()->isOwner() && ! $request->user()->hasPermission('pricing.purchase.view')) {
            $query->where('seller_id', $request->user()->id);
        }

        return response()->json(['data' => $query->latest()->limit(50)->get()->map(fn (Order $order): array => $this->payload($order))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'address_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.sale_price' => ['required', 'integer', 'min:0'],
        ]);
        $order = $this->service->create($request->user(), $validated);

        return response()->json(['data' => $this->payload($order)], 201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        abort_unless($this->service->canView($order, $request->user()), 404);

        return response()->json(['data' => $this->payload($order->load(['items', 'seller', 'customer']))]);
    }

    public function sold(Request $request, Order $order): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->service->markSold($order, $request->user()))]);
    }

    public function transferSeller(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate(['seller_id' => ['required', 'integer', Rule::exists('users', 'id')]]);

        return response()->json(['data' => $this->payload($this->service->transferSeller($order, $request->user(), $validated['seller_id']))]);
    }

    /** @return array<string, mixed> */
    private function payload(Order $order): array
    {
        return [
            'id' => $order->id,
            'status' => $order->status->value,
            'customer_id' => $order->customer_id,
            'seller_id' => $order->seller_id,
            'customer_snapshot' => [
                'name' => $order->customer_name_snapshot,
                'phone' => $order->customer_phone_snapshot,
                'address' => $order->customer_address_snapshot,
            ],
            'items' => $order->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_code' => $item->product_code_snapshot,
                'product_name' => $item->product_name_snapshot,
                'collection_price_snapshot' => $item->collection_price_snapshot,
                'sale_price' => $item->sale_price,
            ])->values()->all(),
        ];
    }
}
