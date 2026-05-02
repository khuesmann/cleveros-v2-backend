<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemFruitResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemFruitEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftItemFruitController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $fruit = DB::transaction(function () use ($validated, $shiftItem) {
            $fruit = ShiftItemFruit::create([
                'shift_item_id' => $shiftItem->id,
                'user_id'       => $validated['user_id'] ?? null,
                'amount'        => $validated['amount'],
            ]);

            $shiftItem->load('order.product.recipe.recipeArticles');
            $recipeArticles = $shiftItem->order?->product?->recipe?->recipeArticles
                ->where('usage_type', 'fruit') ?? collect();

            foreach ($recipeArticles as $ra) {
                ShiftItemFruitEntry::create([
                    'shift_item_fruit_id'        => $fruit->id,
                    'article_name_id'            => $ra->article_name_id,
                    'supplier_id'                => $ra->supplier_id,
                    'planned_amount_per_mixture' => $ra->planned_amount_units,
                    'is_auto_generated'          => true,
                ]);
            }

            return $fruit;
        });

        return response()->json(['data' => new ShiftItemFruitResource($fruit->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $shiftItemFruit->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $shiftItemFruit->user_id,
        ]);

        return response()->json(['data' => new ShiftItemFruitResource($shiftItemFruit->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);
        $shiftItemFruit->delete();
        return response()->json(null, 204);
    }
}
