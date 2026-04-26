<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_columns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_row_id');
            $table->string('name');
            $table->unsignedSmallInteger('sort_number')->default(0);
            $table->timestamps();

            $table->foreign('warehouse_row_id')->references('id')->on('warehouse_rows')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_columns');
    }
};
