<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_semi_finished_product_mixture_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_semi_finished_product_mixture_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('amount', 10, 3)->default(0);
            $table->timestamps();

            $table->foreign('shift_item_semi_finished_product_mixture_id', 'sisfpme_mixture_id_foreign')
                ->references('id')
                ->on('shift_item_semi_finished_product_mixtures')
                ->cascadeOnDelete();
            $table->foreign('product_id', 'sisfpme_product_id_foreign')->references('id')->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_semi_finished_product_mixture_entries');
    }
};
