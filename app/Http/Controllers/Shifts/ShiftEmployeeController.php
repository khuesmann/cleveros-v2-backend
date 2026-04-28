<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftEmployeeResource;
use App\Models\ShiftEmployee;
use App\Models\ShiftItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftEmployeeController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'  => 'required|integer|exists:employees,id',
            'work_step_id' => 'required|integer|exists:work_steps,id',
            'start_time'   => 'nullable|date_format:H:i',
            'end_time'     => 'nullable|date_format:H:i',
            'break_minutes'=> 'nullable|integer|min:0',
        ]);
        $validated['shift_item_id'] = $shiftItem->id;
        $shiftEmployee = ShiftEmployee::create($validated);
        return response()->json(['data' => new ShiftEmployeeResource($shiftEmployee)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftEmployee $shiftEmployee): JsonResponse
    {
        abort_if($shiftEmployee->shift_item_id !== $shiftItem->id, 404);
        $validated = $request->validate([
            'start_time'   => 'nullable|date_format:H:i',
            'end_time'     => 'nullable|date_format:H:i',
            'break_minutes'=> 'nullable|integer|min:0',
        ]);
        $shiftEmployee->update($validated);
        return response()->json(['data' => new ShiftEmployeeResource($shiftEmployee)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftEmployee $shiftEmployee): JsonResponse
    {
        abort_if($shiftEmployee->shift_item_id !== $shiftItem->id, 404);
        $shiftEmployee->delete();
        return response()->json(null, 204);
    }
}
