<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private function loadedProduct(Product $product): Product
    {
        return $product->load(['recipe', 'productionLine', 'palletType', 'articleSubType', 'workSteps.workStep']);
    }

    public function index(): AnonymousResourceCollection
    {
        return ProductResource::collection(
            Product::with(['recipe.recipeArticles', 'recipe.recipeProducts', 'productionLine'])->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_number'         => 'required|string|max:100|unique:products,product_number',
            'name'                   => 'required|string|max:255',
            'recipe_id'              => 'nullable|integer|exists:recipes,id',
            'production_line_id'     => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'         => 'nullable|integer|exists:pallet_types,id',
            'article_sub_type_id'    => 'nullable|integer|exists:article_sub_types,id',
            'mhd_days'               => 'sometimes|integer|min:0',
            'work_shift_capacity'    => 'sometimes|integer|min:0',
            'weight_primary'         => 'nullable|numeric|min:0',
            'price_per_kg_in_cent'   => 'nullable|integer|min:0',
            'is_archived'            => 'nullable|boolean',
            'default_loss_mixture'   => 'nullable|numeric|min:0',
            'default_loss_fruits'    => 'nullable|numeric|min:0',
            'default_loss_packaging' => 'nullable|numeric|min:0',
        ]);
        $product = Product::create($validated);
        return response()->json(['data' => new ProductResource($this->loadedProduct($product))], 201);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(['data' => new ProductResource($this->loadedProduct($product))]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'product_number'         => ['required', 'string', 'max:100', Rule::unique('products', 'product_number')->ignore($product->id)],
            'name'                   => 'required|string|max:255',
            'recipe_id'              => 'nullable|integer|exists:recipes,id',
            'production_line_id'     => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'         => 'nullable|integer|exists:pallet_types,id',
            'article_sub_type_id'    => 'nullable|integer|exists:article_sub_types,id',
            'mhd_days'               => 'sometimes|integer|min:0',
            'work_shift_capacity'    => 'sometimes|integer|min:0',
            'weight_primary'         => 'nullable|numeric|min:0',
            'price_per_kg_in_cent'   => 'nullable|integer|min:0',
            'is_archived'            => 'nullable|boolean',
            'default_loss_mixture'   => 'nullable|numeric|min:0',
            'default_loss_fruits'    => 'nullable|numeric|min:0',
            'default_loss_packaging' => 'nullable|numeric|min:0',
        ]);
        $product->update($validated);
        return response()->json(['data' => new ProductResource($this->loadedProduct($product))]);
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->orders()->exists()) {
            return response()->json(['message' => 'Cannot delete a product that is referenced by orders.'], 422);
        }
        $product->delete();
        return response()->json(null, 204);
    }
}
