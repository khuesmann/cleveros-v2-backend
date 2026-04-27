<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleSubType extends Model
{
    protected $fillable = ['name', 'type_id', 'is_brine'];

    protected $casts = ['is_brine' => 'boolean'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(ArticleType::class, 'type_id');
    }
}
