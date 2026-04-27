<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ArticleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'article_number'    => $this->article_number,
            'supplier_id'       => $this->supplier_id,
            'article_name_id'   => $this->article_name_id,
            'packaging_name_id' => $this->packaging_name_id,
            'sub_type_id'       => $this->sub_type_id,
            'weight_primary'    => $this->weight_primary,
            'weight_unit'       => $this->weight_unit,
            'weight_conversion' => $this->weight_conversion,
            'allergenics'       => $this->allergenics ?? [],
            'supplier'          => SupplierResource::make($this->whenLoaded('supplier')),
            'article_name'      => ArticleNameResource::make($this->whenLoaded('articleName')),
            'packaging_name'    => ArticlePackagingNameResource::make($this->whenLoaded('packagingName')),
            'sub_type'          => ArticleSubTypeResource::make($this->whenLoaded('subType')),
        ];
    }
}
