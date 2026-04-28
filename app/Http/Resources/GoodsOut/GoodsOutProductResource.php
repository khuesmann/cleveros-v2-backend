<?php

namespace App\Http\Resources\GoodsOut;

use App\Http\Resources\Settings\PalletTypeResource;
use App\Http\Resources\Settings\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsOutProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isProduct = $this->saleable instanceof Product;

        return [
            'id'              => $this->id,
            'goods_out_id'    => $this->goods_out_id,
            'saleable_type'   => $isProduct ? 'product' : 'article',
            'saleable_id'     => $this->saleable_id,
            'pallet_type_id'  => $this->pallet_type_id,
            'ordered_amount'  => $this->ordered_amount,
            'units_per_pallet'=> $this->units_per_pallet,
            'is_external'     => $this->is_external,
            'sequence_number' => $this->sequence_number,
            'saleable'        => $isProduct
                                    ? ProductResource::make($this->saleable)
                                    : ($this->saleable ? ['id' => $this->saleable->id, 'article_number' => $this->saleable->article_number ?? null, 'name' => $this->saleable->name ?? null] : null),
            'pallet_type'     => PalletTypeResource::make($this->whenLoaded('palletType')),
        ];
    }
}
