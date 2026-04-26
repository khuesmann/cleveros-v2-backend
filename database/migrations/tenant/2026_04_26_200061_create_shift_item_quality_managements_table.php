<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_quality_managements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id')->unique();
            $table->boolean('machine_hygiene')->default(false);
            $table->boolean('employee_hygiene')->default(false);
            $table->boolean('allergenic_management')->default(false);
            $table->boolean('foreign_body_management')->default(false);
            $table->boolean('labeling')->default(false);
            $table->boolean('sieve')->default(false);
            $table->boolean('eject_checkweighter')->default(false);
            $table->boolean('bandstop_metal')->default(false);
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_quality_managements');
    }
};
