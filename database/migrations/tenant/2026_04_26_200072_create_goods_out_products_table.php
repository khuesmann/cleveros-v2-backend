<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_out_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('goods_out_id');
            $table->morphs('saleable');
            $table->unsignedBigInteger('pallet_type_id')->nullable();
            $table->decimal('ordered_amount', 10, 3)->default(0);
            $table->unsignedSmallInteger('units_per_pallet')->default(0);
            $table->boolean('is_external')->default(false);
            $table->unsignedSmallInteger('sequence_number')->default(0);
            $table->timestamps();

            $table->foreign('goods_out_id')->references('id')->on('goods_outs')->cascadeOnDelete();
            $table->foreign('pallet_type_id')->references('id')->on('pallet_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_out_products');
    }
};
