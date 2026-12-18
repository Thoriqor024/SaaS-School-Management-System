<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->after('nisn');
            $table->string('insurance_provider', 50)->nullable();
            $table->string('insurance_number', 50)->nullable();
            $table->string('dormitory_supervisor_name', 100)->nullable();
            $table->string('dormitory_supervisor_phone', 30)->nullable();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->after('employee_number');
            $table->string('insurance_provider', 50)->nullable();
            $table->string('insurance_number', 50)->nullable();
            $table->string('dormitory_supervisor_name', 100)->nullable();
            $table->string('dormitory_supervisor_phone', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['nik', 'insurance_provider', 'insurance_number', 'dormitory_supervisor_name', 'dormitory_supervisor_phone']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['nik', 'insurance_provider', 'insurance_number', 'dormitory_supervisor_name', 'dormitory_supervisor_phone']);
        });
    }
};
