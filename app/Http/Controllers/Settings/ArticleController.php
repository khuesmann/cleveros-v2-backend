<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticleResource;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min((int) $request->query('per_page', 25), 2000);
        return ArticleResource::collection(
            Article::with(['supplier', 'articleName', 'packagingName', 'subType'])->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_number'    => 'required|string|max:100|unique:articles,article_number',
            'supplier_id'       => 'required|integer|exists:suppliers,id',
            'article_name_id'   => 'required|integer|exists:article_names,id',
            'packaging_name_id' => 'nullable|integer|exists:article_packaging_names,id',
            'sub_type_id'       => 'required|integer|exists:article_sub_types,id',
            'weight_primary'    => 'required|numeric|min:0',
            'weight_unit'       => 'required|string|max:20',
            'weight_conversion' => 'required|numeric|min:0',
            'allergenics'       => 'nullable|array',
            'allergenics.*'     => 'string|max:100',
        ]);

        $article = Article::create($validated);

        return response()->json([
            'data' => new ArticleResource($article->load(['supplier', 'articleName', 'packagingName', 'subType'])),
        ], 201);
    }

    public function show(Article $article): JsonResponse
    {
        return response()->json([
            'data' => new ArticleResource($article->load(['supplier', 'articleName', 'packagingName', 'subType'])),
        ]);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        $validated = $request->validate([
            'article_number'    => ['required', 'string', 'max:100', Rule::unique('articles', 'article_number')->ignore($article->id)],
            'supplier_id'       => 'required|integer|exists:suppliers,id',
            'article_name_id'   => 'required|integer|exists:article_names,id',
            'packaging_name_id' => 'nullable|integer|exists:article_packaging_names,id',
            'sub_type_id'       => 'required|integer|exists:article_sub_types,id',
            'weight_primary'    => 'required|numeric|min:0',
            'weight_unit'       => 'required|string|max:20',
            'weight_conversion' => 'required|numeric|min:0',
            'allergenics'       => 'nullable|array',
            'allergenics.*'     => 'string|max:100',
        ]);

        $article->update($validated);

        return response()->json([
            'data' => new ArticleResource($article->load(['supplier', 'articleName', 'packagingName', 'subType'])),
        ]);
    }

    public function destroy(Article $article): JsonResponse
    {
        $article->delete();
        return response()->json(null, 204);
    }
}
