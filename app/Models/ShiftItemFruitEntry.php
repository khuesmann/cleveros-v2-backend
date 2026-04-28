<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemFruitEntry extends Model
{
    protected $fillable = ['shift_item_fruit_id', 'article_name_id', 'supplier_id', 'planned_amount_per_mixture'];
    protected $casts = ['planned_amount_per_mixture' => 'float'];

    public function fruit(): BelongsTo { return $this->belongsTo(ShiftItemFruit::class, 'shift_item_fruit_id'); }
    public function articleName(): BelongsTo { return $this->belongsTo(ArticleName::class, 'article_name_id'); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class, 'supplier_id'); }
}
