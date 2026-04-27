<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsInStatus extends Model
{
    protected $fillable = ['code', 'name'];

    public function goodsIns(): HasMany
    {
        return $this->hasMany(GoodsIn::class, 'status_id');
    }
}
