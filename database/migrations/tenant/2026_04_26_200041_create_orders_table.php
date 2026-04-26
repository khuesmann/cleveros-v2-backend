<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('production_line_id')->nullable();
            $table->unsignedBigInteger('pallet_type_id')->nullable();
            $table->unsignedInteger('planned_quantity_units')->default(0);
            $table->decimal('planned_quantity_kg', 10, 3)->default(0);
            $table->date('completion_date')->nullable();
            $table->boolean('confirmed')->default(false);
            $table->string('customer_order_number')->nullable();
            $table->unsignedTinyInteger('current_order_state')->default(1);
            $table->unsignedSmallInteger('sort_number')->default(0);
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('production_line_id')->references('id')->on('production_lines')->nullOnDelete();
            $table->foreign('pallet_type_id')->references('id')->on('pallet_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
