<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ArticlePriceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'article_id'    => $this->article_id,
            'article_name'  => $this->whenLoaded('article', fn () => $this->article->articleName?->name),
            'price_in_cent' => $this->price_in_cent,
            'valid_from'    => $this->valid_from?->toDateString(),
        ];
    }
}
