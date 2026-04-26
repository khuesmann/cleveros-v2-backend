<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_number')->unique();
            $table->string('name');
            $table->unsignedBigInteger('recipe_id')->nullable();
            $table->unsignedBigInteger('production_line_id')->nullable();
            $table->unsignedBigInteger('pallet_type_id')->nullable();
            $table->unsignedBigInteger('article_sub_type_id')->nullable();
            $table->unsignedSmallInteger('mhd_days')->default(0);
            $table->unsignedSmallInteger('work_shift_capacity')->default(100);
            $table->decimal('weight_primary', 10, 3)->default(0);
            $table->unsignedInteger('price_per_kg_in_cent')->default(0);
            $table->boolean('is_archived')->default(false);
            $table->string('photo_path')->nullable();
            $table->decimal('default_loss_mixture', 5, 2)->default(0);
            $table->decimal('default_loss_fruits', 5, 2)->default(0);
            $table->decimal('default_loss_packaging', 5, 2)->default(0);
            $table->timestamps();

            $table->foreign('recipe_id')->references('id')->on('recipes')->nullOnDelete();
            $table->foreign('production_line_id')->references('id')->on('production_lines')->nullOnDelete();
            $table->foreign('pallet_type_id')->references('id')->on('pallet_types')->nullOnDelete();
            $table->foreign('article_sub_type_id')->references('id')->on('article_sub_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
