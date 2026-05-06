<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_documentation_employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('shift_item_documentation_employee_type_id');
            $table->unsignedBigInteger('work_step_id')->nullable();
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees')->restrictOnDelete();
            $table->foreign('shift_item_documentation_employee_type_id', 'side_employee_type_id_foreign')
                ->references('id')
                ->on('shift_item_documentation_employee_types')
                ->restrictOnDelete();
            $table->foreign('work_step_id')->references('id')->on('work_steps')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_documentation_employees');
    }
};
