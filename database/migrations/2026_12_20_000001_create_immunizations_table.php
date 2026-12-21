<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('immunizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('school_id')->index();
            $table->uuid('branch_id')->nullable()->index();
            $table->string('patient_type', 16);
            $table->uuid('student_id')->nullable()->index();
            $table->uuid('employee_id')->nullable()->index();
            $table->string('vaccine_name', 120);
            $table->unsignedTinyInteger('dose_number')->default(1);
            $table->date('administered_at');
            $table->uuid('administered_by_employee_id')->nullable()->index();
            $table->string('lot_number', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->date('next_due_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->nullOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('administered_by_employee_id')->references('id')->on('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('immunizations');
    }
};