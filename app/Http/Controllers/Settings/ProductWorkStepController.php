<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ProductWorkStepResource;
use App\Models\Product;
use App\Models\ProductWorkStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductWorkStepController extends Controller
{
    public function store(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'work_step_id' => 'required|integer|exists:work_steps,id',
        ]);
        $validated['product_id']  = $product->id;
        $validated['sort_number'] = ($product->workSteps()->max('sort_number') ?? 0) + 1;
        $pws = ProductWorkStep::create($validated);
        return response()->json(['data' => new ProductWorkStepResource($pws->load('workStep'))], 201);
    }

    public function destroy(Product $product, ProductWorkStep $productWorkStep): JsonResponse
    {
        abort_if($productWorkStep->product_id !== $product->id, 404);
        $productWorkStep->delete();
        return response()->json(null, 204);
    }
}
