<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LotController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_if($request->user()->role?->key === 'SELLER',403);
        return response()->json(['data' => Lot::query()->withCount('products')->orderByDesc('arrived_on')->orderByDesc('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->overseesInventory() || $request->user()->hasPermission('inventory.manage'),403);
        if ($request->has('owner_name')) {
            $data = $request->validate(['owner_name' => 'required|string|max:120', 'arrived_on' => 'required|date_format:Y-m-d']);
            $lot = Lot::create(['display_name' => $data['owner_name'], 'arrived_on' => $data['arrived_on'],
                'internal_code' => 'LOT-'.Str::ulid()]);

            return response()->json(['data' => $lot->loadCount('products')], 201);
        }
        $lot = Lot::create($request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'internal_code' => ['required', 'string', 'max:120', 'unique:lots,internal_code'],
            'arrived_on' => ['required', 'date_format:Y-m-d'],
            'source_seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ]));

        return response()->json(['data' => $lot], 201);
    }

    public function show(Request $request, Lot $lot, \App\Services\ProductSearch $search, ProductController $products): JsonResponse
    {
        abort_if($request->user()->role?->key === 'SELLER',403);
        $query=\App\Models\Product::where('lot_id',$lot->id);
        $search->applyVisibility($query,$request->user());
        return response()->json(['data'=>$lot->toArray()+['products'=>$query->get()->map(fn($p)=>$products->payload($request->user(),$p))]]);
    }
}
