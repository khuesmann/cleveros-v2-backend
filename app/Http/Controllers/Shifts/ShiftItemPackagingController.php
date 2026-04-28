<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemPackagingResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemPackaging;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemPackagingController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'article_id'      => 'nullable|integer|exists:articles,id',
        ]);
        $validated['shift_item_id'] = $shiftItem->id;
        $packaging = ShiftItemPackaging::create($validated);
        return response()->json(['data' => new ShiftItemPackagingResource($packaging)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemPackaging $shiftItemPackaging): JsonResponse
    {
        abort_if($shiftItemPackaging->shift_item_id !== $shiftItem->id, 404);
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'article_id'      => 'nullable|integer|exists:articles,id',
        ]);
        $shiftItemPackaging->update($validated);
        return response()->json(['data' => new ShiftItemPackagingResource($shiftItemPackaging)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemPackaging $shiftItemPackaging): JsonResponse
    {
        abort_if($shiftItemPackaging->shift_item_id !== $shiftItem->id, 404);
        $shiftItemPackaging->delete();
        return response()->json(null, 204);
    }
}
