<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsInLog extends Model
{
    protected $fillable = ['goods_in_id', 'user_id', 'action', 'description'];

    public function goodsIn(): BelongsTo
    {
        return $this->belongsTo(GoodsIn::class, 'goods_in_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
