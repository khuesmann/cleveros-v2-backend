<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_names', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('weight_unit')->default('kg');
            $table->boolean('is_rework')->default(false);
            $table->unsignedBigInteger('sub_type_id');
            $table->timestamps();

            $table->foreign('sub_type_id')->references('id')->on('article_sub_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_names');
    }
};
