<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticleBaseTypeResource;
use App\Models\ArticleBaseType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticleBaseTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ArticleBaseTypeResource::collection(ArticleBaseType::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $model = ArticleBaseType::create($validated);
        return response()->json(['data' => new ArticleBaseTypeResource($model)], 201);
    }

    public function show(ArticleBaseType $articleBaseType): JsonResponse
    {
        return response()->json(['data' => new ArticleBaseTypeResource($articleBaseType)]);
    }

    public function update(Request $request, ArticleBaseType $articleBaseType): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $articleBaseType->update($validated);
        return response()->json(['data' => new ArticleBaseTypeResource($articleBaseType)]);
    }

    public function destroy(ArticleBaseType $articleBaseType): JsonResponse
    {
        $articleBaseType->delete();
        return response()->json(null, 204);
    }
}
