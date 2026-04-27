<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalForm extends Model
{
    protected $fillable = ['name'];

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class, 'legal_form_id');
    }
}
