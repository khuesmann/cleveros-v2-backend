<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_stored_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->integer('units');
            $table->decimal('kg_per_unit', 8, 3);
            $table->integer('products_per_pallet');
            $table->integer('pallets');
            $table->unsignedBigInteger('pallet_type_id');
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('pallet_type_id')->references('id')->on('pallet_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_stored_products');
    }
};
