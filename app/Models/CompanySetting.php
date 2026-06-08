<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'company_name',
        'street',
        'city',
        'zip',
        'country',
        'phone',
        'email',
        'vat_number',
        'website',
        'logo_path',
    ];

    public static function getInstance(): static
    {
        return static::firstOrCreate([]);
    }
}
