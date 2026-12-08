<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $service) {}

    public function index(Request $request): JsonResponse
    {
        if ($request->has('prefix')) {
            $digits = preg_replace('/\D/', '', $request->string('prefix')->value());
            $digits = preg_replace('/^84/', '0', $digits);
            $customers = strlen($digits) >= 4
                ? Customer::where('normalized_phone', 'like', $digits.'%')->latest()->limit(8)->get(['id','name','phone'])
                : [];

            return response()->json(['data' => $customers]);
        }
        try {
            $phone = $request->string('phone')->value();
            if ($phone === '') return response()->json(['data'=>[]]);
            $customers = Customer::query()->where('normalized_phone', app(PhoneNormalizer::class)->normalize($phone))->get();
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $customers->load('addresses')]);
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:160'],
                'phone' => ['required', 'string', 'max:40'],
                'notes' => ['nullable', 'string'],
            ]);
            $result = $this->service->findOrCreate($request->user(), $validated['name'], $validated['phone'], $validated['notes'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $result['customer']], $result['created'] ? 201 : 200);
    }

    public function address(Request $request, Customer $customer): JsonResponse
    {
        try {
            $validated = $request->validate([
                'label' => ['nullable', 'string', 'max:80'],
                'recipient_name' => ['required', 'string', 'max:160'],
                'phone' => ['required', 'string', 'max:40'],
                'address_line' => ['required', 'string', 'max:240'],
                'ward' => ['nullable', 'string', 'max:120'],
                'district' => ['nullable', 'string', 'max:120'],
                'province' => ['nullable', 'string', 'max:120'],
            ]);
            $address = $this->service->addAddress($customer, $validated);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $address], 201);
    }
}
