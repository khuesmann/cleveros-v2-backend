<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_in_haccps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('goods_in_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('delivery_slip')->nullable();
            $table->json('view_control')->nullable();
            $table->decimal('temperature_cargo', 5, 2)->nullable();
            $table->decimal('temperature_between_goods', 5, 2)->nullable();
            $table->json('bio')->nullable();
            $table->timestamps();

            $table->foreign('goods_in_id')->references('id')->on('goods_ins')->cascadeOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->nullOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_in_haccps');
    }
};
