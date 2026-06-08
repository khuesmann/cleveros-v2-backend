<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsInHaccp extends Model
{
    protected $fillable = [
        'goods_in_id', 'supplier_id', 'user_id', 'delivery_slip',
        'view_control', 'temperature_cargo', 'temperature_between_goods', 'bio',
    ];

    protected $casts = [
        'view_control'             => 'array',
        'bio'                      => 'array',
        'temperature_cargo'        => 'decimal:2',
        'temperature_between_goods'=> 'decimal:2',
    ];

    public function goodsIn(): BelongsTo
    {
        return $this->belongsTo(GoodsIn::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
