<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GoodsInArticleSearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('goods_in_articles as gia')
            ->join('articles as a', 'a.id', '=', 'gia.article_id')
            ->join('article_names as an', 'an.id', '=', 'a.article_name_id')
            ->join('goods_ins as gi', 'gi.id', '=', 'gia.goods_in_id')
            ->join('suppliers as s', 's.id', '=', 'gi.supplier_id')
            ->where(function ($query) use ($q) {
                $query->where('an.name', 'like', "%{$q}%")
                      ->orWhere('a.article_number', 'like', "%{$q}%");
            })
            ->select(
                'gia.id as goods_in_article_id',
                'gia.goods_in_id',
                'an.name as article_name',
                'a.article_number',
                'a.weight_unit',
                'gia.lot_number',
                'gia.mhd',
                'gia.delivered_quantity',
                's.name as supplier_name',
                'gi.delivery_date'
            )
            ->orderByDesc('gi.delivery_date')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows]);
    }
}
