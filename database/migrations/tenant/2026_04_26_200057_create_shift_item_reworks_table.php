<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_reworks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('warehouse_item_id'); // FK added in deferred migration
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('amount', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_reworks');
    }
};
