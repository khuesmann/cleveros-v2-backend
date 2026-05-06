<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\LegalFormResource;
use App\Http\Resources\Settings\SupplierResource;
use App\Models\LegalForm;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierController extends Controller
{
    public function legalForms(): JsonResponse
    {
        return response()->json([
            'data' => LegalFormResource::collection(LegalForm::orderBy('name')->get()),
        ]);
    }

    public function index(): AnonymousResourceCollection
    {
        return SupplierResource::collection(
            Supplier::with('legalForm')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'order_email'   => 'nullable|email|max:255',
            'legal_form_id' => 'nullable|integer|exists:legal_forms,id',
        ]);

        $supplier = Supplier::create($validated);

        return response()->json(['data' => new SupplierResource($supplier->load('legalForm'))], 201);
    }

    public function show(Supplier $supplier): JsonResponse
    {
        return response()->json(['data' => new SupplierResource($supplier->load('legalForm'))]);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'order_email'   => 'nullable|email|max:255',
            'legal_form_id' => 'nullable|integer|exists:legal_forms,id',
        ]);

        $supplier->update($validated);

        return response()->json(['data' => new SupplierResource($supplier->load('legalForm'))]);
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        $supplier->delete();
        return response()->json(null, 204);
    }
}
