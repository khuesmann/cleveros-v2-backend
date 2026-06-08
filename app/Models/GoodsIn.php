<?php

namespace App\Models;

use App\Models\DeliveryNoteTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsIn extends Model
{
    protected $fillable = [
        'supplier_id', 'status_id', 'delivery_date',
        'planned_delivery_date', 'delivery_slip', 'comment', 'order_id',
        'delivery_note_template_id',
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

    public function deliveryNoteTemplate(): BelongsTo
    {
        return $this->belongsTo(DeliveryNoteTemplate::class, 'delivery_note_template_id');
    }

    public function haccp(): HasOne
    {
        return $this->hasOne(GoodsInHaccp::class, 'goods_in_id');
    }
}
