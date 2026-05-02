<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\CustomerAddressResource;
use App\Models\CustomerAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerAddressController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return CustomerAddressResource::collection(CustomerAddress::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'name'        => 'nullable|string|max:255',
            'street'      => 'nullable|string|max:255',
            'city'        => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:20',
            'country'     => 'nullable|string|max:100',
            'type'        => 'nullable|in:shipping,delivery',
        ]);

        $address = CustomerAddress::create($validated);

        return response()->json(['data' => new CustomerAddressResource($address)], 201);
    }

    public function show(CustomerAddress $customerAddress): JsonResponse
    {
        return response()->json(['data' => new CustomerAddressResource($customerAddress)]);
    }

    public function update(Request $request, CustomerAddress $customerAddress): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'name'        => 'nullable|string|max:255',
            'street'      => 'nullable|string|max:255',
            'city'        => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:20',
            'country'     => 'nullable|string|max:100',
            'type'        => 'nullable|in:shipping,delivery',
        ]);

        $customerAddress->update($validated);

        return response()->json(['data' => new CustomerAddressResource($customerAddress)]);
    }

    public function destroy(CustomerAddress $customerAddress): JsonResponse
    {
        $customerAddress->delete();
        return response()->json(null, 204);
    }
}
