<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_reworks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('article_name_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('original_weight', 10, 3)->default(0);
            $table->decimal('new_weight', 10, 3)->default(0);
            $table->decimal('amount', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('shift_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('article_name_id')->references('id')->on('article_names')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_reworks');
    }
};
