<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticlePackagingNameResource;
use App\Models\ArticlePackagingName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticlePackagingNameController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ArticlePackagingNameResource::collection(ArticlePackagingName::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $model = ArticlePackagingName::create($validated);
        return response()->json(['data' => new ArticlePackagingNameResource($model)], 201);
    }

    public function show(ArticlePackagingName $articlePackagingName): JsonResponse
    {
        return response()->json(['data' => new ArticlePackagingNameResource($articlePackagingName)]);
    }

    public function update(Request $request, ArticlePackagingName $articlePackagingName): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $articlePackagingName->update($validated);
        return response()->json(['data' => new ArticlePackagingNameResource($articlePackagingName)]);
    }

    public function destroy(ArticlePackagingName $articlePackagingName): JsonResponse
    {
        $articlePackagingName->delete();
        return response()->json(null, 204);
    }
}
