<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('collective_pickups')) {
            return;
        }

        Schema::create('collective_pickups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('forwarder_id')->nullable();
            $table->string('status')->default('open');
            $table->dateTime('collection_at')->nullable();
            $table->timestamps();

            $table->foreign('forwarder_id')->references('id')->on('forwarders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collective_pickups');
    }
};
