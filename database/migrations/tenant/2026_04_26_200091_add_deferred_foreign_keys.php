<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_item_reworks', function (Blueprint $table) {
            $table->foreign('warehouse_item_id')->references('id')->on('warehouse_items')->cascadeOnDelete();
        });

        Schema::table('shift_item_documentation_article_goods_in_articles', function (Blueprint $table) {
            $table->foreign('goods_in_article_id', 'sidagia_gia_id_foreign')->references('id')->on('goods_in_articles')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shift_item_reworks', function (Blueprint $table) {
            $table->dropForeign(['warehouse_item_id']);
        });
        Schema::table('shift_item_documentation_article_goods_in_articles', function (Blueprint $table) {
            $table->dropForeign('sidagia_gia_id_foreign');
        });
    }
};
