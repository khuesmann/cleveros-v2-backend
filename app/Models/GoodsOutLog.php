<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsOutLog extends Model
{
    protected $fillable = ['goods_out_id', 'user_id', 'action', 'description'];

    public function goodsOut(): BelongsTo
    {
        return $this->belongsTo(GoodsOut::class, 'goods_out_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
