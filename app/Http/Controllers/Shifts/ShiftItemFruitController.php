<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemFruitResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemFruitEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemFruitController extends Controller
{
    private function syncEntries(ShiftItemFruit $fruit, array $entries): void
    {
        $fruit->entries()->delete();
        foreach ($entries as $entry) {
            ShiftItemFruitEntry::create([
                'shift_item_fruit_id'       => $fruit->id,
                'article_name_id'           => $entry['article_name_id'],
                'supplier_id'               => $entry['supplier_id'] ?? null,
                'planned_amount_per_mixture'=> $entry['planned_amount_per_mixture'],
            ]);
        }
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'required|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
        ]);

        $fruit = ShiftItemFruit::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);
        $this->syncEntries($fruit, $validated['entries']);

        return response()->json(['data' => new ShiftItemFruitResource($fruit->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'present|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
        ]);

        $shiftItemFruit->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $shiftItemFruit->user_id,
        ]);
        $this->syncEntries($shiftItemFruit, $validated['entries']);

        return response()->json(['data' => new ShiftItemFruitResource($shiftItemFruit->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);
        $shiftItemFruit->delete();
        return response()->json(null, 204);
    }
}
