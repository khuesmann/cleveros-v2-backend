<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return CustomerResource::collection(Customer::with('legalForm')->paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'contact_name'  => 'nullable|string|max:255',
            'legal_form_id' => 'nullable|integer|exists:legal_forms,id',
        ]);

        $customer = Customer::create($validated);

        return response()->json([
            'data' => new CustomerResource($customer->load(['legalForm', 'addresses', 'htSenderNames'])),
        ], 201);
    }

    public function show(Customer $customer): JsonResponse
    {
        return response()->json([
            'data' => new CustomerResource($customer->load(['legalForm', 'addresses', 'htSenderNames'])),
        ]);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'contact_name'  => 'nullable|string|max:255',
            'legal_form_id' => 'nullable|integer|exists:legal_forms,id',
        ]);

        $customer->update($validated);

        return response()->json([
            'data' => new CustomerResource($customer->load(['legalForm', 'addresses', 'htSenderNames'])),
        ]);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $customer->delete();
        return response()->json(null, 204);
    }
}
