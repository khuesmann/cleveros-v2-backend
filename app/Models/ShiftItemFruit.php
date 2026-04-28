<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItemFruit extends Model
{
    protected $fillable = ['shift_item_id', 'user_id', 'amount'];
    protected $casts = ['amount' => 'float'];

    public function shiftItem(): BelongsTo { return $this->belongsTo(ShiftItem::class, 'shift_item_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function entries(): HasMany { return $this->hasMany(ShiftItemFruitEntry::class, 'shift_item_fruit_id'); }
}
