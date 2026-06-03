<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ArticleNutritionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'article_id'    => $this->article_id,
            'article'       => $this->whenLoaded('article', fn() => [
                'id'             => $this->article->id,
                'article_number' => $this->article->article_number,
                'name'           => $this->article->articleName?->name,
            ]),
            'energy_kj'     => $this->energy_kj,
            'energy_kcal'   => $this->energy_kcal,
            'fat'           => $this->fat,
            'saturated_fat' => $this->saturated_fat,
            'carbohydrates' => $this->carbohydrates,
            'sugar'         => $this->sugar,
            'fiber'         => $this->fiber,
            'protein'       => $this->protein,
            'salt'          => $this->salt,
        ];
    }
}
