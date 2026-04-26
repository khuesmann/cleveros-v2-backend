<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_sub_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('type_id');
            $table->boolean('is_brine')->default(false);
            $table->timestamps();

            $table->foreign('type_id')->references('id')->on('article_types')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_sub_types');
    }
};
