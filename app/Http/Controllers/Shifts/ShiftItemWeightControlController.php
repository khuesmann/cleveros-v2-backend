<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemWeightControlResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemWeightControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemWeightControlController extends Controller
{
    private array $rules = [
        'type' => 'required|in:fruits,mixtures',
        'kg'   => 'required|numeric|min:0.001',
    ];

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate($this->rules);
        $validated['shift_item_id'] = $shiftItem->id;

        $wc = ShiftItemWeightControl::create($validated);

        return response()->json(['data' => new ShiftItemWeightControlResource($wc)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemWeightControl $weightControl): JsonResponse
    {
        abort_if($weightControl->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate($this->rules);
        $weightControl->update($validated);

        return response()->json(['data' => new ShiftItemWeightControlResource($weightControl)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemWeightControl $weightControl): JsonResponse
    {
        abort_if($weightControl->shift_item_id !== $shiftItem->id, 404);

        $weightControl->delete();

        return response()->json(null, 204);
    }
}
