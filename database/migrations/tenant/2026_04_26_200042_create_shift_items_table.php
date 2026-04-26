<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shift_type_id');
            $table->unsignedBigInteger('shift_state_id');
            $table->date('shift_date');
            $table->date('mhd')->nullable();
            $table->string('charge')->nullable();
            $table->decimal('amount', 10, 3)->default(0);
            $table->unsignedInteger('planned_quantity_units')->default(0);
            $table->decimal('planned_quantity_kg', 10, 3)->default(0);
            $table->decimal('waste_mixture', 10, 3)->default(0);
            $table->decimal('waste_fruits', 10, 3)->default(0);
            $table->decimal('gas', 8, 2)->default(0);
            $table->time('start_time')->nullable();
            $table->json('total_costs')->nullable();
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->foreign('shift_type_id')->references('id')->on('shift_types')->restrictOnDelete();
            $table->foreign('shift_state_id')->references('id')->on('shift_states')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_items');
    }
};
