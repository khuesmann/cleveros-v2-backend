<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemMixtureEntry extends Model
{
    protected $fillable = ['shift_item_mixture_id', 'article_name_id', 'supplier_id', 'planned_amount_per_mixture', 'is_auto_generated'];
    protected $casts = ['planned_amount_per_mixture' => 'float', 'is_auto_generated' => 'boolean'];

    public function mixture(): BelongsTo { return $this->belongsTo(ShiftItemMixture::class, 'shift_item_mixture_id'); }
    public function articleName(): BelongsTo { return $this->belongsTo(ArticleName::class, 'article_name_id'); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class, 'supplier_id'); }
}
