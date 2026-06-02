<?php

namespace App\Http\Resources\GoodsOut;

use App\Http\Resources\GoodsOut\GoodsOutLogResource;
use App\Http\Resources\GoodsOut\GoodsOutProductResource;
use App\Http\Resources\GoodsOut\GoodsOutStatusResource;
use App\Http\Resources\Settings\CustomerAddressResource;
use App\Http\Resources\Settings\ForwarderResource;
use App\Http\Resources\Settings\DeliveryNoteTemplateResource;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsOutResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                    => $this->id,
            'customer_address_id'   => $this->customer_address_id,
            'forwarder_id'          => $this->forwarder_id,
            'goods_out_status_id'   => $this->goods_out_status_id,
            'delivery_note_template_id' => $this->delivery_note_template_id,
            'delivery_slip'         => $this->delivery_slip,
            'collection_at'         => $this->collection_at?->toDateTimeString(),
            'delivery_at'           => $this->delivery_at?->toDateTimeString(),
            'customer_order_number' => $this->customer_order_number,
            'customer_address'      => CustomerAddressResource::make($this->whenLoaded('customerAddress')),
            'forwarder'             => ForwarderResource::make($this->whenLoaded('forwarder')),
            'status'                => GoodsOutStatusResource::make($this->whenLoaded('status')),
            'delivery_note_template' => DeliveryNoteTemplateResource::make($this->whenLoaded('deliveryNoteTemplate')),
            'logs'                  => GoodsOutLogResource::collection($this->whenLoaded('logs')),
            'products'              => GoodsOutProductResource::collection($this->whenLoaded('products')),
        ];
    }
}
