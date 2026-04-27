<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['name', 'order_email', 'legal_form_id'];

    public function legalForm(): BelongsTo
    {
        return $this->belongsTo(LegalForm::class, 'legal_form_id');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'supplier_id');
    }

    public function goodsIns(): HasMany
    {
        return $this->hasMany(GoodsIn::class, 'supplier_id');
    }
}
