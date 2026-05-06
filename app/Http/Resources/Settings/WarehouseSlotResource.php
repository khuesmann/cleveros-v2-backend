<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseSlotResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'    => $this->id,
            'name'  => $this->name,
            'code'  => $this->code,
            'items' => $this->items->map(fn ($wi) => [
                'id'              => $wi->id,
                'amount'          => $wi->amount,
                'article_name'    => $wi->item?->article?->articleName?->name,
                'article_number'  => $wi->item?->article?->article_number,
                'weight_unit'     => $wi->item?->article?->weight_unit,
                'lot_number'      => $wi->item?->lot_number,
                'mhd'             => $wi->item?->mhd,
                'amount_of_units' => $wi->item?->amount_of_units,
                'goods_in_id'     => $wi->item?->goods_in_id,
            'color'           => $wi->item?->article?->articleName?->subType?->color,
            'reserved'        => $wi->reserved > 0,
            'blocked'         => $wi->blocked > 0,
            ])->values(),
        ];
    }
}
