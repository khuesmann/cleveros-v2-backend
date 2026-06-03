<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('collective_pickup_items')) {
            return;
        }

        Schema::create('collective_pickup_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('collective_pickup_id');
            $table->unsignedBigInteger('goods_out_id');
            $table->timestamps();

            $table->foreign('collective_pickup_id')->references('id')->on('collective_pickups')->cascadeOnDelete();
            $table->foreign('goods_out_id')->references('id')->on('goods_outs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collective_pickup_items');
    }
};
