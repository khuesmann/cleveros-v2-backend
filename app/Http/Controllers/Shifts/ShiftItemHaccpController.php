<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Models\ShiftItem;
use App\Models\ShiftItemProductHaccp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemHaccpController extends Controller
{
    public function index(ShiftItem $shiftItem): JsonResponse
    {
        return response()->json([
            'data' => $shiftItem->productHaccps()->orderBy('time')->get(),
        ]);
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'time'                 => 'required|date_format:H:i',
            'weighing_amount'      => 'nullable|numeric',
            'weighing_value'       => 'nullable|numeric',
            'weighing_packaging'   => 'nullable|numeric',
            'weighing_breading'    => 'nullable|numeric',
            'weighing_cheese'      => 'nullable|numeric',
            'weighing_fruit'       => 'nullable|numeric',
            'temperature'          => 'nullable|numeric',
            'fritteuse_temperature'=> 'nullable|numeric',
            'froster_temperature'  => 'nullable|numeric',
            'is_damaged'           => 'nullable|boolean',
            'metal_fe'             => 'nullable|string',
            'metal_fe2'            => 'nullable|string',
            'metal_nonfe'          => 'nullable|string',
            'metal_sis'            => 'nullable|string',
            'ph'                   => 'nullable|numeric',
            'oxigen'               => 'nullable|numeric',
            'length'               => 'nullable|numeric',
            'width'                => 'nullable|numeric',
            'height'               => 'nullable|numeric',
            'diameter'             => 'nullable|numeric',
            'deep_fryer_polarity'  => 'nullable|numeric',
            'comment'              => 'nullable|string|max:2000',
        ]);

        $validated['user_id'] = auth()->id();

        $existing = $shiftItem->productHaccps()->where('time', 'like', '%' . $validated['time'] . '%')->first();

        if ($existing) {
            $existing->update($validated);
            $entry = $existing->fresh();
        } else {
            $entry = $shiftItem->productHaccps()->create($validated);
        }

        return response()->json(['data' => $entry], $existing ? 200 : 201);
    }
}
