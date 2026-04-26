<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_visual_controls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type');
            $table->timestamp('time')->nullable();
            $table->boolean('parts_without_damage')->default(false);
            $table->boolean('knifes_without_damage')->default(false);
            $table->boolean('hygiene_acceptable')->default(false);
            $table->boolean('sieve_control')->default(false);
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_visual_controls');
    }
};
