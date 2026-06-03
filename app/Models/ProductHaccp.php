<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductHaccp extends Model
{
    protected $fillable = [
        'product_id',
        'weighing_show', 'weighing_target', 'weighing_tolerance_from', 'weighing_tolerance_to', 'weighing_unit',
        'weighing_packaging_show', 'weighing_packaging_target', 'weighing_packaging_tolerance_from', 'weighing_packaging_tolerance_to',
        'weighing_breading_show', 'weighing_breading_target', 'weighing_breading_tolerance_from', 'weighing_breading_tolerance_to',
        'weighing_cheese_show', 'weighing_cheese_target', 'weighing_cheese_tolerance_from', 'weighing_cheese_tolerance_to',
        'weighing_fruit_show', 'weighing_fruit_target', 'weighing_fruit_tolerance_from', 'weighing_fruit_tolerance_to',
        'temperature_show', 'temperature_from', 'temperature_to',
        'temperature_container1', 'temperature_container2', 'temperature_container3',
        'fritteuse_temperature_show', 'fritteuse_temperature_from', 'fritteuse_temperature_to',
        'froster_temperature_show', 'froster_temperature_from', 'froster_temperature_to',
        'metal_show', 'metal_fe', 'metal_fe2', 'metal_nonfe', 'metal_sis',
        'metal_fe_weight', 'metal_fe2_weight', 'metal_nonfe_weight', 'metal_sis_weight',
        'length_show', 'length_target', 'length_from', 'length_to',
        'width_show', 'width_target', 'width_from', 'width_to',
        'height_show', 'height_target', 'height_from', 'height_to',
        'diameter_show', 'diameter_target', 'diameter_from', 'diameter_to',
        'ph_show', 'ph_target', 'ph_from', 'ph_to',
        'rest_oxigen_show', 'rest_oxigen_to',
        'deep_fryer_polarity_show', 'deep_fryer_polarity_max',
        'machine_hygiene_show', 'employee_hygiene_show', 'allergenic_management_show',
        'foreign_body_management_show', 'labeling_show', 'sieve_show',
        'eject_checkweighter_show', 'bandstop_metal_show',
        'is_sample_optional',
    ];

    protected $casts = [
        'weighing_show' => 'boolean', 'weighing_packaging_show' => 'boolean',
        'weighing_breading_show' => 'boolean', 'weighing_cheese_show' => 'boolean',
        'weighing_fruit_show' => 'boolean', 'temperature_show' => 'boolean',
        'fritteuse_temperature_show' => 'boolean', 'froster_temperature_show' => 'boolean',
        'metal_show' => 'boolean', 'metal_fe' => 'boolean', 'metal_fe2' => 'boolean',
        'metal_nonfe' => 'boolean', 'metal_sis' => 'boolean',
        'length_show' => 'boolean', 'width_show' => 'boolean', 'height_show' => 'boolean',
        'diameter_show' => 'boolean', 'ph_show' => 'boolean', 'rest_oxigen_show' => 'boolean',
        'deep_fryer_polarity_show' => 'boolean',
        'machine_hygiene_show' => 'boolean', 'employee_hygiene_show' => 'boolean',
        'allergenic_management_show' => 'boolean', 'foreign_body_management_show' => 'boolean',
        'labeling_show' => 'boolean', 'sieve_show' => 'boolean',
        'eject_checkweighter_show' => 'boolean', 'bandstop_metal_show' => 'boolean',
        'is_sample_optional' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
