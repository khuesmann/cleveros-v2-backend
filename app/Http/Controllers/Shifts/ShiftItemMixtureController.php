<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftItemMixtureController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $mixture = DB::transaction(function () use ($validated, $shiftItem) {
            $mixture = ShiftItemMixture::create([
                'shift_item_id' => $shiftItem->id,
                'user_id'       => $validated['user_id'] ?? null,
                'amount'        => $validated['amount'],
            ]);

            $shiftItem->load('order.product.recipe.recipeArticles');
            $recipeArticles = $shiftItem->order?->product?->recipe?->recipeArticles
                ->where('usage_type', 'mixture') ?? collect();

            foreach ($recipeArticles as $ra) {
                ShiftItemMixtureEntry::create([
                    'shift_item_mixture_id'      => $mixture->id,
                    'article_name_id'            => $ra->article_name_id,
                    'supplier_id'                => $ra->supplier_id,
                    'planned_amount_per_mixture' => $ra->planned_amount_units,
                    'is_auto_generated'          => true,
                ]);
            }

            return $mixture;
        });

        return response()->json(['data' => new ShiftItemMixtureResource($mixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $shiftItemMixture->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $shiftItemMixture->user_id,
        ]);

        return response()->json(['data' => new ShiftItemMixtureResource($shiftItemMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);
        $shiftItemMixture->delete();
        return response()->json(null, 204);
    }
}
