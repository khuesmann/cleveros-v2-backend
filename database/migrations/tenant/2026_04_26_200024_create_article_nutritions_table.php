<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_nutritions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('article_id')->unique();
            $table->decimal('energy_kj', 8, 2)->nullable();
            $table->decimal('energy_kcal', 8, 2)->nullable();
            $table->decimal('fat', 8, 2)->nullable();
            $table->decimal('saturated_fat', 8, 2)->nullable();
            $table->decimal('carbohydrates', 8, 2)->nullable();
            $table->decimal('sugar', 8, 2)->nullable();
            $table->decimal('fiber', 8, 2)->nullable();
            $table->decimal('protein', 8, 2)->nullable();
            $table->decimal('salt', 8, 2)->nullable();
            $table->timestamps();

            $table->foreign('article_id')->references('id')->on('articles')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_nutritions');
    }
};
