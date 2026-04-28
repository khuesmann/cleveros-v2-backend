<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemMixtureEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                        => $this->id,
            'shift_item_mixture_id'     => $this->shift_item_mixture_id,
            'article_name_id'           => $this->article_name_id,
            'supplier_id'               => $this->supplier_id,
            'planned_amount_per_mixture'=> $this->planned_amount_per_mixture,
            'is_auto_generated'         => $this->is_auto_generated,
        ];
    }
}
