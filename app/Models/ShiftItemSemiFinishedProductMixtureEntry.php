<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemSemiFinishedProductMixtureEntry extends Model
{
    protected $table = 'shift_item_semi_finished_product_mixture_entries';
    protected $fillable = ['shift_item_semi_finished_product_mixture_id', 'product_id', 'amount'];
    protected $casts = ['amount' => 'float'];

    public function sfMixture(): BelongsTo { return $this->belongsTo(ShiftItemSemiFinishedProductMixture::class, 'shift_item_semi_finished_product_mixture_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class, 'product_id'); }
}
