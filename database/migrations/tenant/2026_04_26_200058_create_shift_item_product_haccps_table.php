<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_product_haccps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->timestamp('approved_time')->nullable();
            $table->decimal('weighing_amount', 10, 3)->nullable();
            $table->decimal('weighing_value', 10, 3)->nullable();
            $table->decimal('weighing_packaging', 10, 3)->nullable();
            $table->decimal('weighing_breading', 10, 3)->nullable();
            $table->decimal('weighing_cheese', 10, 3)->nullable();
            $table->decimal('weighing_fruit', 10, 3)->nullable();
            $table->decimal('temperature', 5, 2)->nullable();
            $table->decimal('fritteuse_temperature', 5, 2)->nullable();
            $table->decimal('froster_temperature', 5, 2)->nullable();
            $table->boolean('is_damaged')->default(false);
            $table->string('metal_fe')->nullable();
            $table->string('metal_fe2')->nullable();
            $table->string('metal_nonfe')->nullable();
            $table->string('metal_sis')->nullable();
            $table->decimal('ph', 4, 2)->nullable();
            $table->decimal('oxigen', 5, 2)->nullable();
            $table->decimal('length', 8, 2)->nullable();
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('height', 8, 2)->nullable();
            $table->decimal('diameter', 8, 2)->nullable();
            $table->decimal('deep_fryer_polarity', 5, 2)->nullable();
            $table->timestamp('time')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('approved_by_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_product_haccps');
    }
};
