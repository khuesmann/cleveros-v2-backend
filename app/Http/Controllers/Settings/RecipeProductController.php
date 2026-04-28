<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\RecipeProductResource;
use App\Models\Recipe;
use App\Models\RecipeProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecipeProductController extends Controller
{
    public function store(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'product_id'           => 'required|integer|exists:products,id',
            'planned_amount_units' => 'required|numeric|min:0',
        ]);
        $validated['recipe_id'] = $recipe->id;
        $recipeProduct = RecipeProduct::create($validated);
        return response()->json(['data' => new RecipeProductResource($recipeProduct)], 201);
    }

    public function destroy(Recipe $recipe, RecipeProduct $recipeProduct): JsonResponse
    {
        abort_if($recipeProduct->recipe_id !== $recipe->id, 404);
        $recipeProduct->delete();
        return response()->json(null, 204);
    }
}
