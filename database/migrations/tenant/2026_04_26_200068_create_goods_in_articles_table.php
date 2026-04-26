<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_in_articles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('goods_in_id');
            $table->unsignedBigInteger('article_id');
            $table->decimal('delivered_quantity', 10, 3)->default(0);
            $table->unsignedInteger('amount_of_units')->default(0);
            $table->date('mhd')->nullable();
            $table->unsignedSmallInteger('units_per_storage_area')->default(1);
            $table->boolean('is_warehoused')->default(false);
            $table->timestamps();

            $table->foreign('goods_in_id')->references('id')->on('goods_ins')->cascadeOnDelete();
            $table->foreign('article_id')->references('id')->on('articles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_in_articles');
    }
};
