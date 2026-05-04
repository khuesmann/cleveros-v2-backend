<?php

namespace App\Http\Resources\Shifts;

use App\Http\Resources\Orders\OrderResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                     => $this->id,
            'order_id'               => $this->order_id,
            'shift_type_id'          => $this->shift_type_id,
            'shift_state_id'         => $this->shift_state_id,
            'shift_date'             => $this->shift_date?->toDateString(),
            'mhd'                    => $this->mhd?->toDateString(),
            'charge'                 => $this->charge,
            'amount'                 => $this->amount,
            'planned_quantity_units' => $this->planned_quantity_units,
            'planned_quantity_kg'    => $this->planned_quantity_kg,
            'waste_mixture'          => $this->waste_mixture,
            'waste_fruits'           => $this->waste_fruits,
            'gas'                    => $this->gas,
            'start_time'             => $this->start_time,
            'order'                  => OrderResource::make($this->whenLoaded('order')),
            'shift_type'             => ShiftTypeResource::make($this->whenLoaded('shiftType')),
            'shift_state'            => ShiftStateResource::make($this->whenLoaded('shiftState')),
            'mixtures'               => ShiftItemMixtureResource::collection($this->whenLoaded('mixtures')),
            'fruits'                 => ShiftItemFruitResource::collection($this->whenLoaded('fruits')),
            'brines'                 => ShiftItemBrineResource::collection($this->whenLoaded('brines')),
            'packagings'             => ShiftItemPackagingResource::collection($this->whenLoaded('packagings')),
            'employees'              => ShiftEmployeeResource::collection($this->whenLoaded('employees')),
            'sf_mixtures'            => ShiftItemSemiFinishedProductMixtureResource::collection($this->whenLoaded('sfMixtures')),
            'stored_products'        => ShiftItemStoredProductResource::collection($this->whenLoaded('storedProducts')),
            'weight_controls'        => ShiftItemWeightControlResource::collection($this->whenLoaded('weightControls')),
        ];
    }
}
