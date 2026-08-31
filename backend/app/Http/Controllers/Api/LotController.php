<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LotController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Lot::query()->latest()->limit(50)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $lot = Lot::create($request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'internal_code' => ['required', 'string', 'max:120', 'unique:lots,internal_code'],
            'arrived_on' => ['nullable', 'date'],
            'source_seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ]));

        return response()->json(['data' => $lot], 201);
    }

    public function show(Lot $lot): JsonResponse
    {
        return response()->json(['data' => $lot->load('products')]);
    }
}
