<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsInArticle extends Model
{
    protected $fillable = [
        'goods_in_id', 'article_id', 'lot_number', 'delivered_quantity',
        'amount_of_units', 'mhd', 'units_per_storage_area', 'is_warehoused',
    ];

    protected $casts = [
        'mhd'               => 'date',
        'is_warehoused'     => 'boolean',
        'delivered_quantity'=> 'decimal:3',
    ];

    public function goodsIn(): BelongsTo
    {
        return $this->belongsTo(GoodsIn::class, 'goods_in_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }
}
