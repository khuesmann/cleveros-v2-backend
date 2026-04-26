<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_column_id');
            $table->string('name');
            $table->timestamps();

            $table->foreign('warehouse_column_id')->references('id')->on('warehouse_columns')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_slots');
    }
};
