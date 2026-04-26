<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('article_number')->unique();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('article_name_id');
            $table->unsignedBigInteger('packaging_name_id')->nullable();
            $table->unsignedBigInteger('sub_type_id');
            $table->decimal('weight_primary', 10, 3)->default(0);
            $table->string('weight_unit')->default('kg');
            $table->decimal('weight_conversion', 10, 6)->default(1);
            $table->json('allergenics')->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('article_name_id')->references('id')->on('article_names')->restrictOnDelete();
            $table->foreign('packaging_name_id')->references('id')->on('article_packaging_names')->nullOnDelete();
            $table->foreign('sub_type_id')->references('id')->on('article_sub_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
