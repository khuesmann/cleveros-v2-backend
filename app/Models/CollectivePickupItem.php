<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectivePickupItem extends Model
{
    protected $fillable = ['collective_pickup_id', 'goods_out_id'];

    public function collectivePickup(): BelongsTo
    {
        return $this->belongsTo(CollectivePickup::class, 'collective_pickup_id');
    }

    public function goodsOut(): BelongsTo
    {
        return $this->belongsTo(GoodsOut::class, 'goods_out_id');
    }
}
