<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemSemiFinishedProductMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemSemiFinishedProductMixture;
use App\Models\ShiftItemSemiFinishedProductMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemSemiFinishedProductMixtureController extends Controller
{
    private function syncEntries(ShiftItemSemiFinishedProductMixture $sfMixture, array $entries): void
    {
        $sfMixture->entries()->delete();
        foreach ($entries as $entry) {
            ShiftItemSemiFinishedProductMixtureEntry::create([
                'shift_item_semi_finished_product_mixture_id' => $sfMixture->id,
                'product_id' => $entry['product_id'],
                'amount'     => $entry['amount'],
            ]);
        }
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'              => 'required|numeric|min:0',
            'user_id'             => 'nullable|integer|exists:users,id',
            'entries'             => 'required|array',
            'entries.*.product_id'=> 'required|integer|exists:products,id',
            'entries.*.amount'    => 'required|numeric|min:0',
        ]);

        $sfMixture = ShiftItemSemiFinishedProductMixture::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);
        $this->syncEntries($sfMixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $sfMixture): JsonResponse
    {
        abort_if($sfMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'              => 'required|numeric|min:0',
            'user_id'             => 'nullable|integer|exists:users,id',
            'entries'             => 'required|array',
            'entries.*.product_id'=> 'required|integer|exists:products,id',
            'entries.*.amount'    => 'required|numeric|min:0',
        ]);

        $sfMixture->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $sfMixture->user_id,
        ]);
        $this->syncEntries($sfMixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $sfMixture): JsonResponse
    {
        abort_if($sfMixture->shift_item_id !== $shiftItem->id, 404);
        $sfMixture->delete();
        return response()->json(null, 204);
    }
}
