<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsIn extends Model
{
    protected $fillable = [
        'supplier_id', 'status_id', 'delivery_date',
        'planned_delivery_date', 'delivery_slip', 'comment', 'order_id',
    ];

    protected $casts = [
        'delivery_date'         => 'date',
        'planned_delivery_date' => 'date',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(GoodsInStatus::class, 'status_id');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(GoodsInArticle::class, 'goods_in_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GoodsInLog::class, 'goods_in_id')->latest();
    }
}
