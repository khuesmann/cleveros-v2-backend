<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_weightings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('shift_item_weighting_type_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('value', 10, 3);
            $table->timestamp('measured_at')->nullable();
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('shift_item_weighting_type_id')->references('id')->on('shift_item_weighting_types')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_weightings');
    }
};
