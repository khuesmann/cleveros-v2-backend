<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerAddress extends Model
{
    protected $fillable = ['customer_id', 'name', 'street', 'city', 'postal_code', 'country', 'type'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function goodsOuts(): HasMany
    {
        return $this->hasMany(GoodsOut::class, 'customer_address_id');
    }
}
