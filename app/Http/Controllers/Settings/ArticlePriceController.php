<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ArticlePriceResource;
use App\Models\ArticlePrice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ArticlePriceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min((int) $request->query('per_page', 500), 2000);

        return ArticlePriceResource::collection(
            ArticlePrice::with(['article.articleName'])
                ->orderByDesc('valid_from')
                ->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_id'    => 'required|integer|exists:articles,id',
            'price_in_cent' => 'required|integer|min:0',
            'valid_from'    => 'required|date',
        ]);

        $price = ArticlePrice::updateOrCreate(
            ['article_id' => $validated['article_id'], 'valid_from' => $validated['valid_from']],
            ['price_in_cent' => $validated['price_in_cent']]
        );

        return response()->json([
            'data' => new ArticlePriceResource($price->load('article.articleName')),
        ], 201);
    }

    public function destroy(ArticlePrice $articlePrice): JsonResponse
    {
        $articlePrice->delete();
        return response()->json(null, 204);
    }
}
