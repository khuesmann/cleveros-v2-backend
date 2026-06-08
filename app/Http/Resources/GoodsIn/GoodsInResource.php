<?php

namespace App\Http\Resources\GoodsIn;

use App\Http\Resources\GoodsIn\GoodsInHaccpResource;
use App\Http\Resources\Settings\SupplierResource;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsInResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                         => $this->id,
            'supplier_id'                => $this->supplier_id,
            'delivery_note_template_id'  => $this->delivery_note_template_id,
            'delivery_date'              => $this->delivery_date?->toDateString(),
            'planned_delivery_date'      => $this->planned_delivery_date?->toDateString(),
            'delivery_slip'              => $this->delivery_slip,
            'comment'                    => $this->comment,
            'articles_count'             => $this->whenCounted('articles'),
            'supplier'                   => SupplierResource::make($this->whenLoaded('supplier')),
            'status'                     => GoodsInStatusResource::make($this->whenLoaded('status')),
            'articles'                   => GoodsInArticleResource::collection($this->whenLoaded('articles')),
            'logs'                       => GoodsInLogResource::collection($this->whenLoaded('logs')),
            'haccp'                      => $this->whenLoaded('haccp', fn () => $this->haccp ? new GoodsInHaccpResource($this->haccp) : null),
        ];
    }
}
