<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_steps', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('work_step_type_id');
            $table->timestamps();

            $table->foreign('work_step_type_id')->references('id')->on('work_step_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_steps');
    }
};
