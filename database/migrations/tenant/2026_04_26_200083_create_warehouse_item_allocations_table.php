<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_item_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_item_id');
            $table->morphs('allocator');
            $table->decimal('amount', 10, 3)->default(0);
            $table->decimal('old_amount', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('warehouse_item_id')->references('id')->on('warehouse_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_item_allocations');
    }
};
