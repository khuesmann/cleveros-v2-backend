<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_mixture_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_mixture_id');
            $table->unsignedBigInteger('article_name_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->decimal('planned_amount_per_mixture', 10, 3)->default(0);
            $table->boolean('is_auto_generated')->default(false);
            $table->timestamps();

            $table->foreign('shift_item_mixture_id')->references('id')->on('shift_item_mixtures')->cascadeOnDelete();
            $table->foreign('article_name_id')->references('id')->on('article_names')->restrictOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_mixture_entries');
    }
};
