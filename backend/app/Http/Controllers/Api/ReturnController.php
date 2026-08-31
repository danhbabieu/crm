<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReturnController extends Controller
{
    public function __construct(private readonly ReturnService $service) {}

    public function relist(Request $request, Product $product): JsonResponse
    {
        return response()->json(['data' => $this->service->relist($product, $request->user())]);
    }
}
