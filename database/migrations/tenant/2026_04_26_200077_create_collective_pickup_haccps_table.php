<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collective_pickup_haccps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('collective_pickup_id')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->json('view_control')->nullable();
            $table->decimal('temperature_cargo', 5, 2)->nullable();
            $table->timestamps();

            $table->foreign('collective_pickup_id')->references('id')->on('collective_pickups')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collective_pickup_haccps');
    }
};
