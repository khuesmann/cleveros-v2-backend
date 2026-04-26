<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_work_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('work_step_id');
            $table->unsignedSmallInteger('sort_number')->default(0);
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('work_step_id')->references('id')->on('work_steps')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_work_steps');
    }
};
