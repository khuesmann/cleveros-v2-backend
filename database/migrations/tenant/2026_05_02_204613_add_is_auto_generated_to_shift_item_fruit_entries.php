<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_item_fruit_entries', function (Blueprint $table) {
            $table->boolean('is_auto_generated')->default(false)->after('planned_amount_per_mixture');
        });
    }

    public function down(): void
    {
        Schema::table('shift_item_fruit_entries', function (Blueprint $table) {
            $table->dropColumn('is_auto_generated');
        });
    }
};
