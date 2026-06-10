<?php

namespace App\Http\Controllers\Traceability;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OrderTraceMaterialsController extends Controller
{
    public function show(Order $order): JsonResponse
    {
        $rows = DB::table('shift_items as si')
            ->join('shift_item_documentation_articles as sida', 'sida.shift_item_id', '=', 'si.id')
            ->join('shift_item_documentation_article_goods_in_articles as sidagia', 'sidagia.shift_item_documentation_article_id', '=', 'sida.id')
            ->join('goods_in_articles as gia', 'gia.id', '=', 'sidagia.goods_in_article_id')
            ->join('goods_ins as gi', 'gi.id', '=', 'gia.goods_in_id')
            ->join('suppliers as s', 's.id', '=', 'gi.supplier_id')
            ->join('articles as a', 'a.id', '=', 'gia.article_id')
            ->join('article_names as an', 'an.id', '=', 'a.article_name_id')
            ->where('si.order_id', $order->id)
            ->select(
                'gia.id as goods_in_article_id',
                'gia.goods_in_id',
                'an.name as article_name',
                'a.article_number',
                'gia.lot_number',
                'gia.mhd',
                's.name as supplier_name',
                'gi.delivery_date'
            )
            ->distinct()
            ->get();

        return response()->json(['data' => $rows]);
    }
}
