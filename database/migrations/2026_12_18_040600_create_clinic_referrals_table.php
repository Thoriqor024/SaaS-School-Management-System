<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_referrals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('clinic_visit_id')->constrained('clinic_visits')->cascadeOnDelete();
            $table->foreignUuid('referral_facility_id')->constrained('referral_facilities')->cascadeOnDelete();
            $table->foreignUuid('practitioner_id')->constrained('medical_practitioners')->cascadeOnDelete();
            $table->string('referral_number')->unique();
            $table->string('referral_type', 32); // supporting_exam | specialist_consultation | emergency_inpatient
            $table->json('requested_exams')->nullable();
            $table->text('clinical_summary');
            $table->string('billing_guarantor', 32); // school_foundation | bpjs | guardian_self
            $table->string('escort_name')->nullable();
            $table->string('escort_phone', 32)->nullable();
            $table->boolean('guardian_consent_given')->default(false);
            $table->string('guardian_contacted_name')->nullable();
            $table->timestamp('guardian_contacted_at')->nullable();
            $table->string('consent_channel')->nullable();
            $table->string('status', 32)->default('pending_departure'); // pending_departure | at_hospital | completed_returned
            $table->text('hospital_feedback_notes')->nullable();
            $table->string('result_attachment_path')->nullable();
            $table->string('post_hospital_disposition', 32)->nullable(); // normal_activity | uks_isolation | dorm_outpatient_meds | sent_home_sick | no_pe_sports
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_referrals');
    }
};
