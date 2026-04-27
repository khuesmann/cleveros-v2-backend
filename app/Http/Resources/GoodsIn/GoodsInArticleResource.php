<?php

namespace App\Http\Resources\GoodsIn;

use App\Http\Resources\Settings\ArticleResource;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsInArticleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                    => $this->id,
            'article_id'            => $this->article_id,
            'lot_number'            => $this->lot_number,
            'delivered_quantity'    => $this->delivered_quantity,
            'amount_of_units'       => $this->amount_of_units,
            'mhd'                   => $this->mhd?->toDateString(),
            'units_per_storage_area'=> $this->units_per_storage_area,
            'is_warehoused'         => $this->is_warehoused,
            'article'               => ArticleResource::make($this->whenLoaded('article')),
        ];
    }
}
