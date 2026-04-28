<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemMixtureController extends Controller
{
    private function syncEntries(ShiftItemMixture $mixture, array $entries): void
    {
        $mixture->entries()->delete();
        foreach ($entries as $entry) {
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'     => $mixture->id,
                'article_name_id'           => $entry['article_name_id'],
                'supplier_id'               => $entry['supplier_id'] ?? null,
                'planned_amount_per_mixture'=> $entry['planned_amount_per_mixture'],
                'is_auto_generated'         => $entry['is_auto_generated'] ?? false,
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
            'entries.*.is_auto_generated'          => 'nullable|boolean',
        ]);

        $mixture = ShiftItemMixture::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);
        $this->syncEntries($mixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemMixtureResource($mixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'required|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
            'entries.*.is_auto_generated'          => 'nullable|boolean',
        ]);

        $shiftItemMixture->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $shiftItemMixture->user_id,
        ]);
        $this->syncEntries($shiftItemMixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemMixtureResource($shiftItemMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);
        $shiftItemMixture->delete();
        return response()->json(null, 204);
    }
}
