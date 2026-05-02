<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemSemiFinishedProductMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemSemiFinishedProductMixture;
use App\Models\ShiftItemSemiFinishedProductMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftItemSemiFinishedProductMixtureController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $sfMixture = DB::transaction(function () use ($validated, $shiftItem) {
            $sfMixture = ShiftItemSemiFinishedProductMixture::create([
                'shift_item_id' => $shiftItem->id,
                'user_id'       => $validated['user_id'] ?? null,
                'amount'        => $validated['amount'],
            ]);

            $shiftItem->load('order.product.recipe.recipeProducts');
            $recipeProducts = $shiftItem->order?->product?->recipe?->recipeProducts ?? collect();

            foreach ($recipeProducts as $rp) {
                ShiftItemSemiFinishedProductMixtureEntry::create([
                    'shift_item_semi_finished_product_mixture_id' => $sfMixture->id,
                    'product_id' => $rp->product_id,
                    'amount'     => $rp->planned_amount_units,
                ]);
            }

            return $sfMixture;
        });

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $sfMixture): JsonResponse
    {
        abort_if($sfMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $sfMixture->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $sfMixture->user_id,
        ]);

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $sfMixture): JsonResponse
    {
        abort_if($sfMixture->shift_item_id !== $shiftItem->id, 404);
        $sfMixture->delete();
        return response()->json(null, 204);
    }
}
