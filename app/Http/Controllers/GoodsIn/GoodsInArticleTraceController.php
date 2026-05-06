<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class GoodsInArticleTraceController extends Controller
{
    public function show(GoodsIn $goodsIn, GoodsInArticle $goodsInArticle): JsonResponse
    {
        abort_if($goodsInArticle->goods_in_id !== $goodsIn->id, 404);

        $goodsInArticle->load(['article.articleName']);

        $orderRows = DB::table('shift_item_documentation_article_goods_in_articles as sidagia')
            ->join('shift_item_documentation_articles as sida', 'sida.id', '=', 'sidagia.shift_item_documentation_article_id')
            ->join('shift_items as si', 'si.id', '=', 'sida.shift_item_id')
            ->join('orders as o', 'o.id', '=', 'si.order_id')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->where('sidagia.goods_in_article_id', $goodsInArticle->id)
            ->select('o.id as order_id', 'o.order_number', 'o.product_id', 'p.name as product_name', 'si.shift_date')
            ->distinct()
            ->get();

        $productIds = $orderRows->pluck('product_id')->unique()->values();

        // goods_out_products has no order_id FK — we retrieve all shipments of each
        // product, which over-includes but is the safe/conservative choice for recall.
        $goodsOutsByProduct = $productIds->isNotEmpty()
            ? DB::table('goods_out_products as gop')
                ->join('goods_outs as go', 'go.id', '=', 'gop.goods_out_id')
                ->join('customer_addresses as ca', 'ca.id', '=', 'go.customer_address_id')
                ->join('customers as c', 'c.id', '=', 'ca.customer_id')
                ->where('gop.saleable_type', \App\Models\Product::class)
                ->whereIn('gop.saleable_id', $productIds)
                ->select('gop.saleable_id as product_id', 'go.id as goods_out_id', 'go.delivery_at', 'c.name as customer')
                ->distinct()
                ->get()
                ->groupBy('product_id')
            : collect();

        $orders = $orderRows->map(function ($row) use ($goodsOutsByProduct) {
            $goodsOuts = ($goodsOutsByProduct->get($row->product_id) ?? collect())
                ->map(fn ($g) => [
                    'goods_out_id' => $g->goods_out_id,
                    'delivery_at'  => $g->delivery_at ? substr($g->delivery_at, 0, 10) : null,
                    'customer'     => $g->customer,
                ])->values();

            return [
                'order_id'     => $row->order_id,
                'order_number' => $row->order_number,
                'product_name' => $row->product_name,
                'shift_date'   => $row->shift_date ? substr($row->shift_date, 0, 10) : null,
                'goods_outs'   => $goodsOuts,
            ];
        })->values();

        $warehouseRow = DB::table('warehouse_items as wi')
            ->leftJoin('warehouse_slots as ws', 'ws.id', '=', 'wi.warehouse_slot_id')
            ->leftJoin('warehouse_columns as wc', 'wc.id', '=', 'ws.warehouse_column_id')
            ->leftJoin('warehouse_rows as wr', 'wr.id', '=', 'wc.warehouse_row_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'wr.warehouse_id')
            ->where('wi.item_type', \App\Models\GoodsInArticle::class)
            ->where('wi.item_id', $goodsInArticle->id)
            ->select(
                'wi.amount', 'wi.reserved', 'wi.blocked',
                'ws.code as slot_code', 'ws.name as slot_name',
                'wc.name as column_name',
                'wr.name as row_name',
                'w.id as warehouse_id', 'w.name as warehouse_name'
            )
            ->first();

        $warehouse = $warehouseRow ? [
            'amount'         => (float) $warehouseRow->amount,
            'reserved'       => (float) $warehouseRow->reserved,
            'blocked'        => (float) $warehouseRow->blocked,
            'slot'           => $warehouseRow->slot_code ?? $warehouseRow->slot_name,
            'warehouse_id'   => $warehouseRow->warehouse_id,
            'warehouse_name' => $warehouseRow->warehouse_name,
            'row'            => $warehouseRow->row_name,
            'column'         => $warehouseRow->column_name,
        ] : null;

        return response()->json([
            'data' => [
                'article_name'       => $goodsInArticle->article?->articleName?->name,
                'article_number'     => $goodsInArticle->article?->article_number,
                'lot_number'         => $goodsInArticle->lot_number,
                'mhd'                => $goodsInArticle->mhd?->toDateString(),
                'delivered_quantity' => (float) $goodsInArticle->delivered_quantity,
                'weight_unit'        => $goodsInArticle->article?->weight_unit,
                'warehouse'          => $warehouse,
                'orders'             => $orders,
            ],
        ]);
    }
}
