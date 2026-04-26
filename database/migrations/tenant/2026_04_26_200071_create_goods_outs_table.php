<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_outs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_address_id');
            $table->unsignedBigInteger('forwarder_id')->nullable();
            $table->unsignedBigInteger('goods_out_status_id');
            $table->unsignedBigInteger('ht_sender_name_id')->nullable();
            $table->string('delivery_slip')->nullable();
            $table->dateTime('collection_at')->nullable();
            $table->dateTime('delivery_at')->nullable();
            $table->string('customer_order_number')->nullable();
            $table->timestamps();

            $table->foreign('customer_address_id')->references('id')->on('customer_addresses')->restrictOnDelete();
            $table->foreign('forwarder_id')->references('id')->on('forwarders')->nullOnDelete();
            $table->foreign('goods_out_status_id')->references('id')->on('goods_out_statuses')->restrictOnDelete();
            $table->foreign('ht_sender_name_id')->references('id')->on('ht_sender_names')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_outs');
    }
};
