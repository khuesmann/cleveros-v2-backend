<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\RecipeResource;
use App\Models\Recipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class RecipeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return RecipeResource::collection(
            Recipe::withCount([
                'recipeArticles as fruits_count' => fn($q) => $q->where('usage_type', 'fruit'),
                'recipeArticles as brines_count' => fn($q) => $q->where('usage_type', 'brine'),
                'recipeProducts',
            ])->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipe_number' => 'required|string|max:100|unique:recipes,recipe_number',
            'name'          => 'required|string|max:255',
            'unit_type'     => 'required|string|max:20',
            'comment'       => 'nullable|string',
        ]);
        $recipe = Recipe::create($validated);
        return response()->json(['data' => new RecipeResource($recipe->load(['recipeArticles', 'recipeProducts']))], 201);
    }

    public function show(Recipe $recipe): JsonResponse
    {
        return response()->json(['data' => new RecipeResource($recipe->load([
            'recipeArticles.articleName',
            'recipeArticles.supplier',
            'recipeProducts.product',
        ]))]);
    }

    public function update(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'recipe_number' => ['required', 'string', 'max:100', Rule::unique('recipes', 'recipe_number')->ignore($recipe->id)],
            'name'          => 'required|string|max:255',
            'unit_type'     => 'required|string|max:20',
            'comment'       => 'nullable|string',
        ]);
        $recipe->update($validated);
        return response()->json(['data' => new RecipeResource($recipe->load(['recipeArticles', 'recipeProducts']))]);
    }

    public function destroy(Recipe $recipe): JsonResponse
    {
        $recipe->delete();
        return response()->json(null, 204);
    }
}
