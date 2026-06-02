<?php

namespace App\Models;

use App\Models\DeliveryNoteTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsOut extends Model
{
    protected $fillable = [
        'customer_address_id', 'forwarder_id', 'goods_out_status_id',
        'delivery_note_template_id', 'delivery_slip', 'collection_at',
        'delivery_at', 'customer_order_number',
    ];

    protected $casts = [
        'collection_at' => 'datetime',
        'delivery_at'   => 'datetime',
    ];

    public function customerAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_address_id');
    }

    public function forwarder(): BelongsTo
    {
        return $this->belongsTo(Forwarder::class, 'forwarder_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(GoodsOutStatus::class, 'goods_out_status_id');
    }

    public function deliveryNoteTemplate(): BelongsTo
    {
        return $this->belongsTo(DeliveryNoteTemplate::class, 'delivery_note_template_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GoodsOutLog::class, 'goods_out_id')->latest();
    }

    public function products(): HasMany
    {
        return $this->hasMany(GoodsOutProduct::class, 'goods_out_id');
    }

    public function collectivePickupItem(): HasOne
    {
        return $this->hasOne(CollectivePickupItem::class, 'goods_out_id');
    }
}
