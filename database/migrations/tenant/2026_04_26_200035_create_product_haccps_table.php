<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_haccps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->unique();

            // Weighing
            $table->boolean('weighing_show')->default(false);
            $table->decimal('weighing_target', 8, 3)->nullable();
            $table->decimal('weighing_tolerance_from', 8, 3)->nullable();
            $table->decimal('weighing_tolerance_to', 8, 3)->nullable();
            $table->string('weighing_unit')->nullable();

            // Weighing packaging
            $table->boolean('weighing_packaging_show')->default(false);
            $table->decimal('weighing_packaging_target', 8, 3)->nullable();
            $table->decimal('weighing_packaging_tolerance_from', 8, 3)->nullable();
            $table->decimal('weighing_packaging_tolerance_to', 8, 3)->nullable();

            // Weighing breading
            $table->boolean('weighing_breading_show')->default(false);
            $table->decimal('weighing_breading_target', 8, 3)->nullable();
            $table->decimal('weighing_breading_tolerance_from', 8, 3)->nullable();
            $table->decimal('weighing_breading_tolerance_to', 8, 3)->nullable();

            // Weighing cheese
            $table->boolean('weighing_cheese_show')->default(false);
            $table->decimal('weighing_cheese_target', 8, 3)->nullable();
            $table->decimal('weighing_cheese_tolerance_from', 8, 3)->nullable();
            $table->decimal('weighing_cheese_tolerance_to', 8, 3)->nullable();

            // Weighing fruit
            $table->boolean('weighing_fruit_show')->default(false);
            $table->decimal('weighing_fruit_target', 8, 3)->nullable();
            $table->decimal('weighing_fruit_tolerance_from', 8, 3)->nullable();
            $table->decimal('weighing_fruit_tolerance_to', 8, 3)->nullable();

            // Temperature
            $table->boolean('temperature_show')->default(false);
            $table->decimal('temperature_from', 5, 2)->nullable();
            $table->decimal('temperature_to', 5, 2)->nullable();
            $table->string('temperature_container1')->nullable();
            $table->string('temperature_container2')->nullable();
            $table->string('temperature_container3')->nullable();

            // Fritteuse temperature
            $table->boolean('fritteuse_temperature_show')->default(false);
            $table->decimal('fritteuse_temperature_from', 5, 2)->nullable();
            $table->decimal('fritteuse_temperature_to', 5, 2)->nullable();

            // Froster temperature
            $table->boolean('froster_temperature_show')->default(false);
            $table->decimal('froster_temperature_from', 5, 2)->nullable();
            $table->decimal('froster_temperature_to', 5, 2)->nullable();

            // Metal
            $table->boolean('metal_show')->default(false);
            $table->string('metal_fe')->nullable();
            $table->string('metal_fe2')->nullable();
            $table->string('metal_nonfe')->nullable();
            $table->string('metal_sis')->nullable();
            $table->decimal('metal_fe_weight', 6, 3)->nullable();
            $table->decimal('metal_fe2_weight', 6, 3)->nullable();
            $table->decimal('metal_nonfe_weight', 6, 3)->nullable();
            $table->decimal('metal_sis_weight', 6, 3)->nullable();

            // Length
            $table->boolean('length_show')->default(false);
            $table->decimal('length_target', 8, 2)->nullable();
            $table->decimal('length_from', 8, 2)->nullable();
            $table->decimal('length_to', 8, 2)->nullable();

            // Width
            $table->boolean('width_show')->default(false);
            $table->decimal('width_target', 8, 2)->nullable();
            $table->decimal('width_from', 8, 2)->nullable();
            $table->decimal('width_to', 8, 2)->nullable();

            // Height
            $table->boolean('height_show')->default(false);
            $table->decimal('height_target', 8, 2)->nullable();
            $table->decimal('height_from', 8, 2)->nullable();
            $table->decimal('height_to', 8, 2)->nullable();

            // Diameter
            $table->boolean('diameter_show')->default(false);
            $table->decimal('diameter_target', 8, 2)->nullable();
            $table->decimal('diameter_from', 8, 2)->nullable();
            $table->decimal('diameter_to', 8, 2)->nullable();

            // PH
            $table->boolean('ph_show')->default(false);
            $table->decimal('ph_target', 4, 2)->nullable();
            $table->decimal('ph_from', 4, 2)->nullable();
            $table->decimal('ph_to', 4, 2)->nullable();

            // Rest oxygen
            $table->boolean('rest_oxigen_show')->default(false);
            $table->decimal('rest_oxigen_to', 5, 2)->nullable();

            // Deep fryer polarity
            $table->boolean('deep_fryer_polarity_show')->default(false);
            $table->decimal('deep_fryer_polarity_max', 5, 2)->nullable();

            // Misc booleans
            $table->boolean('machine_hygiene_show')->default(false);
            $table->boolean('employee_hygiene_show')->default(false);
            $table->boolean('allergenic_management_show')->default(false);
            $table->boolean('foreign_body_management_show')->default(false);
            $table->boolean('labeling_show')->default(false);
            $table->boolean('sieve_show')->default(false);
            $table->boolean('eject_checkweighter_show')->default(false);
            $table->boolean('bandstop_metal_show')->default(false);
            $table->boolean('is_sample_optional')->default(true);

            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_haccps');
    }
};
