<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticlePrice extends Model
{
    protected $fillable = [
        'article_id',
        'price_in_cent',
        'valid_from',
    ];

    protected $casts = [
        'valid_from' => 'date',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }
}
