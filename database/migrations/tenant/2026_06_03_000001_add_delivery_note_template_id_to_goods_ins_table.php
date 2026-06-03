<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('goods_ins', function (Blueprint $table) {
            $table->foreignId('delivery_note_template_id')
                ->nullable()
                ->after('order_id')
                ->constrained('delivery_note_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('goods_ins', function (Blueprint $table) {
            $table->dropForeign(['delivery_note_template_id']);
            $table->dropColumn('delivery_note_template_id');
        });
    }
};
