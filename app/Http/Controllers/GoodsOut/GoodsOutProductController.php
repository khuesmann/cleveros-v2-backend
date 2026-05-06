<?php

namespace App\Http\Controllers\GoodsOut;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsOut\GoodsOutProductResource;
use App\Models\Article;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GoodsOutProductController extends Controller
{
    private array $typeMap = [
        'product' => Product::class,
        'article' => Article::class,
    ];

    public function store(Request $request, GoodsOut $goodsOut): JsonResponse
    {
        $validated = $request->validate([
            'saleable_type'   => ['required', 'string', Rule::in(['product', 'article'])],
            'saleable_id'     => 'required|integer',
            'pallet_type_id'  => 'nullable|integer|exists:pallet_types,id',
            'ordered_amount'  => 'required|numeric|min:0',
            'units_per_pallet'=> 'required|integer|min:0',
            'is_external'     => 'required|boolean',
            'sequence_number' => 'required|integer|min:0',
        ]);

        $morphClass = $this->typeMap[$validated['saleable_type']];
        $saleable = $morphClass::find($validated['saleable_id']);
        if (!$saleable) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'saleable_id' => ['The selected saleable_id is invalid.'],
            ]);
        }

        $lineItem = GoodsOutProduct::create([
            'goods_out_id'    => $goodsOut->id,
            'saleable_type'   => $morphClass,
            'saleable_id'     => $validated['saleable_id'],
            'pallet_type_id'  => $validated['pallet_type_id'] ?? null,
            'ordered_amount'  => $validated['ordered_amount'],
            'units_per_pallet'=> $validated['units_per_pallet'],
            'is_external'     => $validated['is_external'],
            'sequence_number' => $validated['sequence_number'],
        ]);

        $lineItem->load(['saleable', 'palletType']);
        if ($lineItem->saleable instanceof Article) {
            $lineItem->saleable->load('articleName');
        }

        return response()->json(['data' => new GoodsOutProductResource($lineItem)], 201);
    }

    public function update(Request $request, GoodsOut $goodsOut, GoodsOutProduct $goodsOutProduct): JsonResponse
    {
        abort_if($goodsOutProduct->goods_out_id !== $goodsOut->id, 404);

        $validated = $request->validate([
            'pallet_type_id'  => 'nullable|integer|exists:pallet_types,id',
            'ordered_amount'  => 'nullable|numeric|min:0',
            'units_per_pallet'=> 'nullable|integer|min:0',
            'is_external'     => 'nullable|boolean',
            'sequence_number' => 'nullable|integer|min:0',
        ]);

        $goodsOutProduct->update($validated);

        $goodsOutProduct->load(['saleable', 'palletType']);
        if ($goodsOutProduct->saleable instanceof Article) {
            $goodsOutProduct->saleable->load('articleName');
        }

        return response()->json(['data' => new GoodsOutProductResource($goodsOutProduct)]);
    }

    public function destroy(GoodsOut $goodsOut, GoodsOutProduct $goodsOutProduct): JsonResponse
    {
        abort_if($goodsOutProduct->goods_out_id !== $goodsOut->id, 404);
        $goodsOutProduct->delete();
        return response()->json(null, 204);
    }
}
