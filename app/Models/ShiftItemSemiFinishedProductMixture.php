<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItemSemiFinishedProductMixture extends Model
{
    protected $table = 'shift_item_semi_finished_product_mixtures';
    protected $fillable = ['shift_item_id', 'user_id', 'amount'];
    protected $casts = ['amount' => 'float'];

    public function shiftItem(): BelongsTo { return $this->belongsTo(ShiftItem::class, 'shift_item_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function entries(): HasMany { return $this->hasMany(ShiftItemSemiFinishedProductMixtureEntry::class, 'shift_item_semi_finished_product_mixture_id'); }
}
