<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Models\GoodsIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class GoodsInTraceController extends Controller
{
    public function show(GoodsIn $goodsIn): JsonResponse
    {
        $goodsIn->load(['supplier', 'articles.article.articleName']);

        $articles = $goodsIn->articles->map(function ($gia) {
            $productionCount = DB::table('shift_item_documentation_article_goods_in_articles')
                ->where('goods_in_article_id', $gia->id)
                ->count();

            return [
                'goods_in_article_id'    => $gia->id,
                'article_id'             => $gia->article_id,
                'article_number'         => $gia->article?->article_number,
                'article_name'           => $gia->article?->articleName?->name,
                'lot_number'             => $gia->lot_number,
                'mhd'                    => $gia->mhd?->toDateString(),
                'delivered_quantity'     => $gia->delivered_quantity,
                'production_usage_count' => $productionCount,
            ];
        });

        return response()->json([
            'data' => [
                'goods_in_id' => $goodsIn->id,
                'supplier'    => [
                    'id'   => $goodsIn->supplier?->id,
                    'name' => $goodsIn->supplier?->name,
                ],
                'articles'    => $articles,
            ],
        ]);
    }
}
