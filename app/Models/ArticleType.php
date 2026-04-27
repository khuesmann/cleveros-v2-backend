<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArticleType extends Model
{
    protected $fillable = ['name', 'base_type_id'];

    public function baseType(): BelongsTo
    {
        return $this->belongsTo(ArticleBaseType::class, 'base_type_id');
    }

    public function subTypes(): HasMany
    {
        return $this->hasMany(ArticleSubType::class, 'type_id');
    }
}
