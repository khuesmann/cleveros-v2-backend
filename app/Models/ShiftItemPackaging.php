<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemPackaging extends Model
{
    protected $fillable = ['shift_item_id', 'article_name_id', 'supplier_id', 'article_id'];

    public function shiftItem(): BelongsTo { return $this->belongsTo(ShiftItem::class, 'shift_item_id'); }
    public function articleName(): BelongsTo { return $this->belongsTo(ArticleName::class, 'article_name_id'); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class, 'supplier_id'); }
    public function article(): BelongsTo { return $this->belongsTo(Article::class, 'article_id'); }
}
