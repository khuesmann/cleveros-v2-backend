<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArticleBaseType extends Model
{
    protected $fillable = ['name'];

    public function types(): HasMany
    {
        return $this->hasMany(ArticleType::class, 'base_type_id');
    }
}
