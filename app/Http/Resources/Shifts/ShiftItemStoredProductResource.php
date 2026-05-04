<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemStoredProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'shift_item_id'       => $this->shift_item_id,
            'units'               => $this->units,
            'kg_per_unit'         => (float) $this->kg_per_unit,
            'products_per_pallet' => $this->products_per_pallet,
            'pallets'             => $this->pallets,
            'pallet_type_id'      => $this->pallet_type_id,
            'pallet_type'         => $this->palletType?->name,
            'warehoused'          => $this->warehoused,
            'warehouse_slots'     => $this->whenLoaded('warehouseItems', fn () =>
                $this->warehouseItems
                    ->map(fn ($wi) => $wi->slot?->code ?? $wi->slot?->name)
                    ->filter()
                    ->values()
            ),
        ];
    }
}
