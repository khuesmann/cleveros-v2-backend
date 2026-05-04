<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_weight_controls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->enum('type', ['fruits', 'mixtures']);
            $table->decimal('kg', 8, 3);
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_weight_controls');
    }
};
