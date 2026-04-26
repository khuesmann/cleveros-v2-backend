<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_packagings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('article_name_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('article_id')->nullable();
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('article_name_id')->references('id')->on('article_names')->restrictOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->nullOnDelete();
            $table->foreign('article_id')->references('id')->on('articles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_packagings');
    }
};
