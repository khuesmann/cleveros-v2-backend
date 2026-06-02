<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('goods_outs', function (Blueprint $table) {
            $table->foreignId('delivery_note_template_id')
                ->nullable()
                ->after('ht_sender_name_id')
                ->constrained('delivery_note_templates')
                ->nullOnDelete();

            $table->dropForeign(['ht_sender_name_id']);
            $table->dropColumn('ht_sender_name_id');
        });
    }

    public function down(): void
    {
        Schema::table('goods_outs', function (Blueprint $table) {
            $table->dropForeign(['delivery_note_template_id']);
            $table->dropColumn('delivery_note_template_id');
            $table->unsignedBigInteger('ht_sender_name_id')->nullable();
            $table->foreign('ht_sender_name_id')->references('id')->on('ht_sender_names')->nullOnDelete();
        });
    }
};
