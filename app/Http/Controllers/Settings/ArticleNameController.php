<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticleNameResource;
use App\Models\ArticleName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticleNameController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ArticleNameResource::collection(
            ArticleName::with('subType')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'weight_unit' => 'required|string|max:20',
            'is_rework'   => 'boolean',
            'sub_type_id' => 'required|integer|exists:article_sub_types,id',
        ]);

        $model = ArticleName::create($validated);

        return response()->json(['data' => new ArticleNameResource($model->load('subType'))], 201);
    }

    public function show(ArticleName $articleName): JsonResponse
    {
        return response()->json(['data' => new ArticleNameResource($articleName->load('subType'))]);
    }

    public function update(Request $request, ArticleName $articleName): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'weight_unit' => 'required|string|max:20',
            'is_rework'   => 'boolean',
            'sub_type_id' => 'required|integer|exists:article_sub_types,id',
        ]);

        $articleName->update($validated);

        return response()->json(['data' => new ArticleNameResource($articleName->load('subType'))]);
    }

    public function destroy(ArticleName $articleName): JsonResponse
    {
        $articleName->delete();
        return response()->json(null, 204);
    }
}
