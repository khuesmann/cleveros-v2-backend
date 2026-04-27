<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PalletType extends Model
{
    protected $fillable = ['name', 'is_mixable', 'color'];

    protected $casts = ['is_mixable' => 'boolean'];
}
