<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_documentation_article_goods_in_articles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_documentation_article_id');
            $table->unsignedBigInteger('goods_in_article_id'); // FK added in deferred migration
            $table->timestamps();

            $table->foreign('shift_item_documentation_article_id', 'sidagia_article_id_foreign')
                ->references('id')
                ->on('shift_item_documentation_articles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_documentation_article_goods_in_articles');
    }
};
