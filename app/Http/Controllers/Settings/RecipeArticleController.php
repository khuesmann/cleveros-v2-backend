<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\RecipeArticleResource;
use App\Models\Recipe;
use App\Models\RecipeArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecipeArticleController extends Controller
{
    public function store(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'article_name_id'      => 'required|integer|exists:article_names,id',
            'supplier_id'          => 'nullable|integer|exists:suppliers,id',
            'usage_type'           => ['required', 'string', Rule::in(['mixture', 'fruit', 'brine'])],
            'sort_number'          => 'required|integer|min:0',
            'planned_amount_units' => 'required|numeric|min:0',
        ]);
        $validated['recipe_id'] = $recipe->id;
        $recipeArticle = RecipeArticle::create($validated);
        return response()->json(['data' => new RecipeArticleResource($recipeArticle)], 201);
    }

    public function destroy(Recipe $recipe, RecipeArticle $recipeArticle): JsonResponse
    {
        abort_if($recipeArticle->recipe_id !== $recipe->id, 404);
        $recipeArticle->delete();
        return response()->json(null, 204);
    }
}
