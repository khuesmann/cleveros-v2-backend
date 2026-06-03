<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectivePickup extends Model
{
    protected $fillable = ['forwarder_id', 'status', 'collection_at'];

    protected $casts = ['collection_at' => 'datetime'];

    public function forwarder(): BelongsTo
    {
        return $this->belongsTo(Forwarder::class, 'forwarder_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CollectivePickupItem::class, 'collective_pickup_id');
    }
}
