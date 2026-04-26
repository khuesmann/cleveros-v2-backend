<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('base_type_id');
            $table->timestamps();

            $table->foreign('base_type_id')->references('id')->on('article_base_types')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_types');
    }
};
