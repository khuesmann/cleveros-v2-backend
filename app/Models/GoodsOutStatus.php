<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsOutStatus extends Model
{
    protected $fillable = ['code', 'name'];

    public function goodsOuts(): HasMany
    {
        return $this->hasMany(GoodsOut::class, 'goods_out_status_id');
    }
}
