<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemResource;
use App\Models\Order;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ShiftItemController extends Controller
{
    private function loadedShiftItem(ShiftItem $shiftItem): ShiftItem
    {
        return $shiftItem->load([
            'order.product.recipe.recipeArticles',
            'order.product.recipe.recipeProducts',
            'shiftType', 'shiftState',
            'mixtures.entries', 'fruits.entries',
            'brines', 'packagings', 'employees', 'sfMixtures.entries',
            'storedProducts.warehouseItems.slot', 'storedProducts.palletType',
            'weightControls',
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        if ($request->filled('from') && $request->filled('to')) {
            return ShiftItemResource::collection(
                ShiftItem::with(['order.product', 'shiftType', 'shiftState'])
                    ->whereDate('shift_date', '>=', $request->from)
                    ->whereDate('shift_date', '<=', $request->to)
                    ->orderBy('shift_date')
                    ->orderBy('shift_type_id')
                    ->get()
            );
        }

        return ShiftItemResource::collection(
            ShiftItem::with(['order', 'shiftType', 'shiftState'])->latest()->paginate(25)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id'              => 'required|integer|exists:orders,id',
            'shift_type_id'         => 'required|integer|exists:shift_types,id',
            'shift_date'            => 'required|date',
            'charge'                => 'nullable|string|max:100',
            'amount'                => 'nullable|numeric|min:0|max:100',
            'mhd'                   => 'nullable|date',
            'planned_quantity_units'=> 'nullable|integer|min:0',
            'planned_quantity_kg'   => 'nullable|numeric|min:0',
        ]);

        $scheduledState = ShiftState::where('code', 'scheduled')->firstOrFail();
        $validated['shift_state_id'] = $scheduledState->id;

        $shiftItem = ShiftItem::create($validated);
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))], 201);
    }

    public function show(ShiftItem $shiftItem): JsonResponse
    {
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))]);
    }

    public function update(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'shift_date'            => 'sometimes|date',
            'charge'                => 'nullable|string|max:100',
            'amount'                => 'nullable|numeric|min:0|max:100',
            'mhd'                   => 'nullable|date',
            'planned_quantity_units'=> 'nullable|integer|min:0',
            'planned_quantity_kg'   => 'nullable|numeric|min:0',
            'waste_mixture'         => 'nullable|numeric|min:0',
            'waste_fruits'          => 'nullable|numeric|min:0',
            'gas'                   => 'nullable|numeric|min:0',
            'start_time'            => 'nullable|date_format:H:i',
            'shift_state_id'        => 'prohibited',
        ]);

        $shiftItem->update($validated);
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))]);
    }

    public function destroy(ShiftItem $shiftItem): JsonResponse
    {
        $shiftItem->delete();
        return response()->json(null, 204);
    }

    public function advance(ShiftItem $shiftItem): JsonResponse
    {
        $transitions = [
            'scheduled'  => 'production',
            'production' => 'prove',
            'prove'      => 'completed',
        ];

        $shiftItem->load('shiftState');
        $currentCode = $shiftItem->shiftState->code;

        if (!isset($transitions[$currentCode])) {
            return response()->json(['message' => 'No further transition available.'], 422);
        }

        $nextCode = $transitions[$currentCode];

        DB::transaction(function () use ($shiftItem, $nextCode, $transitions) {
            $nextState = ShiftState::where('code', $nextCode)->firstOrFail();
            $shiftItem->update(['shift_state_id' => $nextState->id]);

            $order = Order::findOrFail($shiftItem->order_id);

            if ($nextCode === 'production' && $order->current_order_state < 2) {
                $order->update(['current_order_state' => 2]);
            }

            if ($nextCode === 'completed') {
                $allDone = !ShiftItem::where('order_id', $order->id)
                    ->whereHas('shiftState', fn ($q) => $q->where('code', '!=', 'completed'))
                    ->exists();
                if ($allDone) {
                    $order->update(['current_order_state' => 3]);
                }
            }
        });

        $shiftItem->refresh();
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))]);
    }
}
