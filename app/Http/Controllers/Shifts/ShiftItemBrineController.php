<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemBrineResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemBrine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemBrineController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'amount'          => 'required|numeric|min:0',
        ]);
        $validated['shift_item_id'] = $shiftItem->id;
        $brine = ShiftItemBrine::create($validated);
        return response()->json(['data' => new ShiftItemBrineResource($brine)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemBrine $shiftItemBrine): JsonResponse
    {
        abort_if($shiftItemBrine->shift_item_id !== $shiftItem->id, 404);
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'amount'          => 'required|numeric|min:0',
        ]);
        $shiftItemBrine->update($validated);
        return response()->json(['data' => new ShiftItemBrineResource($shiftItemBrine)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemBrine $shiftItemBrine): JsonResponse
    {
        abort_if($shiftItemBrine->shift_item_id !== $shiftItem->id, 404);
        $shiftItemBrine->delete();
        return response()->json(null, 204);
    }
}
