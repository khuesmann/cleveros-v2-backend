<?php

namespace App\Http\Resources\GoodsIn;

use App\Http\Resources\Settings\SupplierResource;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsInHaccpResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                        => $this->id,
            'supplier_id'               => $this->supplier_id,
            'delivery_slip'             => $this->delivery_slip,
            'view_control'              => $this->view_control,
            'temperature_cargo'         => $this->temperature_cargo,
            'temperature_between_goods' => $this->temperature_between_goods,
            'bio'                       => $this->bio,
            'supplier'                  => SupplierResource::make($this->whenLoaded('supplier')),
        ];
    }
}
