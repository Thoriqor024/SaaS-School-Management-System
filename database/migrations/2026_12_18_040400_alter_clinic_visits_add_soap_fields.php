<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_visits', function (Blueprint $table) {
            $table->foreignUuid('practitioner_id')->nullable()->constrained('medical_practitioners')->nullOnDelete();
            $table->foreignUuid('icd10_id')->nullable()->constrained('icd10_codes')->nullOnDelete();
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment_notes')->nullable();
            $table->text('plan')->nullable();
            $table->boolean('is_finalized')->default(false);
            $table->timestamp('finalized_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clinic_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('practitioner_id');
            $table->dropConstrainedForeignId('icd10_id');
            $table->dropColumn(['subjective', 'objective', 'assessment_notes', 'plan', 'is_finalized', 'finalized_at']);
        });
    }
};
