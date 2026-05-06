<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticleSubTypeResource;
use App\Models\ArticleSubType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticleSubTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ArticleSubTypeResource::collection(
            ArticleSubType::with('type.baseType')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'type_id'  => 'required|integer|exists:article_types,id',
            'is_brine' => 'boolean',
        ]);
        $model = ArticleSubType::create($validated);
        return response()->json(['data' => new ArticleSubTypeResource($model->load('type.baseType'))], 201);
    }

    public function show(ArticleSubType $articleSubType): JsonResponse
    {
        return response()->json(['data' => new ArticleSubTypeResource($articleSubType->load('type.baseType'))]);
    }

    public function update(Request $request, ArticleSubType $articleSubType): JsonResponse
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'type_id'  => 'required|integer|exists:article_types,id',
            'is_brine' => 'boolean',
        ]);
        $articleSubType->update($validated);
        return response()->json(['data' => new ArticleSubTypeResource($articleSubType->load('type.baseType'))]);
    }

    public function destroy(ArticleSubType $articleSubType): JsonResponse
    {
        $articleSubType->delete();
        return response()->json(null, 204);
    }
}
