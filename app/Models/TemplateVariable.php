<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemplateVariable extends Model
{
    protected $fillable = ['key', 'value'];

    public static function resolve(string $text): string
    {
        if (trim($text) === '') return $text;

        $map = static::pluck('value', 'key')->all();
        if (empty($map)) return $text;

        $search  = array_map(fn ($k) => '{{'.$k.'}}', array_keys($map));
        $replace = array_values($map);

        return str_replace($search, $replace, $text);
    }
}
