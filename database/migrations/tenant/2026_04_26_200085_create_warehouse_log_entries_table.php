<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_log_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_item_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->decimal('amount_before', 10, 3)->default(0);
            $table->decimal('amount_after', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('warehouse_item_id')->references('id')->on('warehouse_items')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_log_entries');
    }
};
