<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_items', function (Blueprint $table) {
            $table->unsignedBigInteger('labor_cost')->nullable()->after('total_costs');
        });
    }

    public function down(): void
    {
        Schema::table('shift_items', function (Blueprint $table) {
            $table->dropColumn('labor_cost');
        });
    }
};
