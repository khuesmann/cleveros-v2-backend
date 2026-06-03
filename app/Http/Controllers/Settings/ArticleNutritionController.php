<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticleNutritionResource;
use App\Models\ArticleNutrition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticleNutritionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ArticleNutritionResource::collection(
            ArticleNutrition::with('article.articleName')
                ->orderBy('id')
                ->paginate(request()->integer('per_page', 25))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_id'    => 'required|integer|exists:articles,id|unique:article_nutritions,article_id',
            'energy_kj'     => 'nullable|numeric|min:0',
            'energy_kcal'   => 'nullable|numeric|min:0',
            'fat'           => 'nullable|numeric|min:0',
            'saturated_fat' => 'nullable|numeric|min:0',
            'carbohydrates' => 'nullable|numeric|min:0',
            'sugar'         => 'nullable|numeric|min:0',
            'fiber'         => 'nullable|numeric|min:0',
            'protein'       => 'nullable|numeric|min:0',
            'salt'          => 'nullable|numeric|min:0',
        ]);

        $model = ArticleNutrition::create($validated);
        $model->load('article.articleName');

        return response()->json(['data' => new ArticleNutritionResource($model)], 201);
    }

    public function show(ArticleNutrition $articleNutrition): JsonResponse
    {
        $articleNutrition->load('article.articleName');
        return response()->json(['data' => new ArticleNutritionResource($articleNutrition)]);
    }

    public function update(Request $request, ArticleNutrition $articleNutrition): JsonResponse
    {
        $validated = $request->validate([
            'energy_kj'     => 'nullable|numeric|min:0',
            'energy_kcal'   => 'nullable|numeric|min:0',
            'fat'           => 'nullable|numeric|min:0',
            'saturated_fat' => 'nullable|numeric|min:0',
            'carbohydrates' => 'nullable|numeric|min:0',
            'sugar'         => 'nullable|numeric|min:0',
            'fiber'         => 'nullable|numeric|min:0',
            'protein'       => 'nullable|numeric|min:0',
            'salt'          => 'nullable|numeric|min:0',
        ]);

        $articleNutrition->update($validated);
        $articleNutrition->load('article.articleName');

        return response()->json(['data' => new ArticleNutritionResource($articleNutrition)]);
    }

    public function destroy(ArticleNutrition $articleNutrition): JsonResponse
    {
        $articleNutrition->delete();
        return response()->json(null, 204);
    }
}
