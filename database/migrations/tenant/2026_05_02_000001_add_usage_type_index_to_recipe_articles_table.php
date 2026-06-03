<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipe_articles', function (Blueprint $table) {
            $table->index(['recipe_id', 'usage_type']);
        });
    }

    public function down(): void
    {
        Schema::table('recipe_articles', function (Blueprint $table) {
            $table->dropIndex(['recipe_id', 'usage_type']);
        });
    }
};
