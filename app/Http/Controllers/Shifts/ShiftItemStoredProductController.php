<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemStoredProductResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemStoredProduct;
use App\Models\WarehouseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftItemStoredProductController extends Controller
{
    private array $rules = [
        'units'               => 'required|integer|min:1',
        'kg_per_unit'         => 'required|numeric|min:0.001',
        'products_per_pallet' => 'required|integer|min:1',
        'pallets'             => 'required|integer|min:1',
        'pallet_type_id'      => 'required|integer|exists:pallet_types,id',
    ];

    // Intentionally minimal payload for the warehouse assignment page — not the full resource.
    public function show(ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        $storedProduct->load(['palletType', 'shiftItem.order.product']);

        return response()->json([
            'data' => [
                'id'            => $storedProduct->id,
                'shift_item_id' => $storedProduct->shift_item_id,
                'pallets'       => $storedProduct->pallets,
                'pallet_type'   => $storedProduct->palletType?->name,
                'product_name'  => $storedProduct->shiftItem?->order?->product?->name,
            ],
        ]);
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate($this->rules);
        $validated['shift_item_id'] = $shiftItem->id;

        $storedProduct = ShiftItemStoredProduct::create($validated);
        $storedProduct->load(['palletType', 'warehouseItems.slot']);

        return response()->json(['data' => new ShiftItemStoredProductResource($storedProduct)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        abort_if($storedProduct->shift_item_id !== $shiftItem->id, 404);

        if ($storedProduct->warehoused) {
            return response()->json(['message' => 'Cannot edit a warehoused stored product.'], 422);
        }

        $validated = $request->validate($this->rules);
        $storedProduct->update($validated);
        $storedProduct->load(['palletType', 'warehouseItems.slot']);

        return response()->json(['data' => new ShiftItemStoredProductResource($storedProduct)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        abort_if($storedProduct->shift_item_id !== $shiftItem->id, 404);

        if ($storedProduct->warehoused) {
            return response()->json(['message' => 'Cannot delete a warehoused stored product.'], 422);
        }

        $storedProduct->warehouseItems()->delete();
        $storedProduct->delete();

        return response()->json(null, 204);
    }

    public function assignSlots(Request $request, ShiftItem $shiftItem, ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        abort_if($storedProduct->shift_item_id !== $shiftItem->id, 404);

        if ($storedProduct->warehoused) {
            return response()->json(['message' => 'Slots are already assigned.'], 422);
        }

        $validated = $request->validate([
            'slots'   => 'required|array',
            'slots.*' => 'integer|distinct|exists:warehouse_slots,id',
        ]);

        if (count($validated['slots']) !== $storedProduct->pallets) {
            return response()->json([
                'message' => "Expected {$storedProduct->pallets} slots, got " . count($validated['slots']) . '.',
            ], 422);
        }

        DB::transaction(function () use ($storedProduct, $validated) {
            $storedProduct->warehouseItems()->delete();

            foreach ($validated['slots'] as $slotId) {
                WarehouseItem::create([
                    'warehouse_slot_id' => $slotId,
                    'item_type'         => ShiftItemStoredProduct::class,
                    'item_id'           => $storedProduct->id,
                    'amount'            => $storedProduct->products_per_pallet,
                    'reserved'          => 0,
                    'blocked'           => 0,
                ]);
            }
        });

        $storedProduct->load(['palletType', 'warehouseItems.slot']);

        return response()->json(['data' => new ShiftItemStoredProductResource($storedProduct)]);
    }
}
