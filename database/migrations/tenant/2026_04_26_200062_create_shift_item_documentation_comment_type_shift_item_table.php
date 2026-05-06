<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_documentation_comment_type_shift_item', function (Blueprint $table) {
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('shift_item_documentation_comment_type_id');
            $table->timestamps();
            $table->primary(['shift_item_id', 'shift_item_documentation_comment_type_id']);

            $table->foreign('shift_item_id', 'sidcctsi_shift_item_id_foreign')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('shift_item_documentation_comment_type_id', 'sidcctsi_comment_type_id_foreign')
                ->references('id')
                ->on('shift_item_documentation_comment_types')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_documentation_comment_type_shift_item');
    }
};
