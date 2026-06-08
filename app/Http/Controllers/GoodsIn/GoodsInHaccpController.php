<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsIn\GoodsInResource;
use App\Models\GoodsIn;
use App\Models\GoodsInHaccp;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GoodsInHaccpController extends Controller
{
    public function upsert(Request $request, GoodsIn $goodsIn): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id'                          => 'nullable|integer|exists:suppliers,id',
            'delivery_slip'                        => 'nullable|string|max:255',
            'view_control'                         => 'required|array',
            'view_control.is_truck_clean'          => 'required|boolean',
            'view_control.is_packaging_clean'      => 'required|boolean',
            'view_control.is_damaged'              => 'required|boolean',
            'view_control.is_labeled_correctly'    => 'required|boolean',
            'view_control.is_mhd_correct'          => 'required|boolean',
            'view_control.is_looking_typically'    => 'required|boolean',
            'temperature_cargo'                    => 'nullable|numeric',
            'temperature_between_goods'            => 'nullable|numeric',
            'bio'                                  => 'nullable|array',
            'bio.bio_labeling_correct'             => 'required_with:bio|boolean',
            'bio.bio_amounts_correct'              => 'required_with:bio|boolean',
        ]);

        GoodsInHaccp::updateOrCreate(
            ['goods_in_id' => $goodsIn->id],
            array_merge($validated, [
                'goods_in_id'   => $goodsIn->id,
                'supplier_id'   => $validated['supplier_id'] ?? $goodsIn->supplier_id,
                'delivery_slip' => $validated['delivery_slip'] ?? $goodsIn->delivery_slip,
                'user_id'       => $request->user()->id,
            ])
        );

        $goodsIn->load(['supplier', 'status', 'articles.article.articleName', 'logs', 'deliveryNoteTemplate', 'haccp.supplier']);

        return response()->json(['data' => new GoodsInResource($goodsIn)]);
    }

    public function destroy(GoodsIn $goodsIn): Response
    {
        $haccp = $goodsIn->haccp;
        abort_if($haccp === null, 404);
        $haccp->delete();

        return response()->noContent();
    }

    public function pdf(GoodsIn $goodsIn): Response
    {
        abort_if($goodsIn->haccp === null, 404, 'No HACCP record for this goods-in.');

        $goodsIn->load([
            'supplier',
            'articles.article.articleName',
            'articles.article.packagingName',
            'haccp.supplier',
            'haccp.user',
        ]);

        $pdf = Pdf::loadView('print.goods-in-haccp.index', [
            'goodsIn' => $goodsIn,
            'haccp'   => $goodsIn->haccp,
        ]);

        return $pdf->download("haccp-{$goodsIn->id}.pdf");
    }
}
