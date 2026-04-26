<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_articles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('recipe_id');
            $table->unsignedBigInteger('article_name_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('usage_type');
            $table->unsignedSmallInteger('sort_number')->default(0);
            $table->decimal('planned_amount_units', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('recipe_id')->references('id')->on('recipes')->cascadeOnDelete();
            $table->foreign('article_name_id')->references('id')->on('article_names')->restrictOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_articles');
    }
};
