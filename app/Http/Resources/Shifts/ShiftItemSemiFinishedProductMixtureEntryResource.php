<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemSemiFinishedProductMixtureEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                                          => $this->id,
            'shift_item_semi_finished_product_mixture_id' => $this->shift_item_semi_finished_product_mixture_id,
            'product_id'                                  => $this->product_id,
            'amount'                                      => $this->amount,
        ];
    }
}
