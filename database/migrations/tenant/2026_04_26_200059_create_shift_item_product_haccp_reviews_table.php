<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_product_haccp_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_reviewed')->default(false);
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_product_haccp_reviews');
    }
};
