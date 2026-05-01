<?php

namespace App\Http\Resources\Orders;

use App\Http\Resources\Settings\PalletTypeResource;
use App\Http\Resources\Settings\ProductionLineResource;
use App\Http\Resources\Settings\ProductResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                     => $this->id,
            'order_number'           => $this->order_number,
            'product_id'             => $this->product_id,
            'production_line_id'     => $this->production_line_id,
            'pallet_type_id'         => $this->pallet_type_id,
            'planned_quantity_units' => $this->planned_quantity_units,
            'planned_quantity_kg'    => $this->planned_quantity_kg,
            'completion_date'        => $this->completion_date?->toDateString(),
            'confirmed'              => $this->confirmed,
            'customer_order_number'  => $this->customer_order_number,
            'current_order_state'    => $this->current_order_state,
            'sort_number'            => $this->sort_number,
            'created_at'             => $this->created_at?->toDateTimeString(),
            'shift_items_count'      => $this->shift_items_count ?? 0,
            'product'                => ProductResource::make($this->whenLoaded('product')),
            'production_line'        => ProductionLineResource::make($this->whenLoaded('productionLine')),
            'pallet_type'            => PalletTypeResource::make($this->whenLoaded('palletType')),
            'shift_items'            => $this->whenLoaded('shiftItems', fn () => $this->shiftItems->map(fn ($s) => [
                'id'         => $s->id,
                'charge'     => $s->charge,
                'shift_date' => $s->shift_date?->toDateString(),
                'state_name' => $s->shiftState?->name,
                'state_code' => $s->shiftState?->code,
            ])),
        ];
    }
}
