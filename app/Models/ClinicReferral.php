<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicReferral extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'branch_id', 'clinic_visit_id', 'referral_facility_id',
        'practitioner_id', 'referral_number', 'referral_type', 'requested_exams',
        'clinical_summary', 'billing_guarantor', 'escort_name', 'escort_phone',
        'guardian_consent_given', 'guardian_contacted_name', 'guardian_contacted_at',
        'consent_channel', 'status', 'hospital_feedback_notes',
        'result_attachment_path', 'post_hospital_disposition',
    ];

    protected function casts(): array
    {
        return [
            'requested_exams' => 'array',
            'guardian_consent_given' => 'boolean',
            'guardian_contacted_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(ClinicVisit::class, 'clinic_visit_id');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(ReferralFacility::class, 'referral_facility_id');
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(MedicalPractitioner::class, 'practitioner_id');
    }
}
