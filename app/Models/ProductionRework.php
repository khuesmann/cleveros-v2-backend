<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionRework extends Model
{
    protected $fillable = [
        'shift_id', 'product_id', 'article_name_id',
        'user_id', 'original_weight', 'new_weight', 'amount',
    ];

    public function shift(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class);
    }
}
