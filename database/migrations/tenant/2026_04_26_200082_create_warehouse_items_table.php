<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_slot_id')->nullable();
            $table->morphs('item');
            $table->decimal('amount', 10, 3)->default(0);
            $table->decimal('reserved', 10, 3)->default(0);
            $table->decimal('blocked', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('warehouse_slot_id')->references('id')->on('warehouse_slots')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_items');
    }
};
