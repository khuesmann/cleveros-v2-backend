<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticleTypeResource;
use App\Models\ArticleType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticleTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ArticleTypeResource::collection(
            ArticleType::with('baseType')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'         => 'required|string|max:255',
            'base_type_id' => 'required|integer|exists:article_base_types,id',
        ]);
        $model = ArticleType::create($validated);
        return response()->json(['data' => new ArticleTypeResource($model->load('baseType'))], 201);
    }

    public function show(ArticleType $articleType): JsonResponse
    {
        return response()->json(['data' => new ArticleTypeResource($articleType->load('baseType'))]);
    }

    public function update(Request $request, ArticleType $articleType): JsonResponse
    {
        $validated = $request->validate([
            'name'         => 'required|string|max:255',
            'base_type_id' => 'required|integer|exists:article_base_types,id',
        ]);
        $articleType->update($validated);
        return response()->json(['data' => new ArticleTypeResource($articleType->load('baseType'))]);
    }

    public function destroy(ArticleType $articleType): JsonResponse
    {
        $articleType->delete();
        return response()->json(null, 204);
    }
}
