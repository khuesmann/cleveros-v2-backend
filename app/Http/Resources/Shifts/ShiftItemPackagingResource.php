<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemPackagingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'shift_item_id'   => $this->shift_item_id,
            'article_name_id' => $this->article_name_id,
            'supplier_id'     => $this->supplier_id,
            'article_id'      => $this->article_id,
        ];
    }
}
