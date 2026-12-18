<?php

namespace App\Http\Requests;

use App\Models\MedicalPractitioner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClinicReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'school_id' => ['nullable', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'clinic_visit_id' => ['required', 'uuid', 'exists:clinic_visits,id'],
            'referral_facility_id' => ['required', 'uuid', 'exists:referral_facilities,id'],
            'practitioner_id' => ['required', 'uuid', 'exists:medical_practitioners,id'],
            'referral_type' => ['required', Rule::in(['supporting_exam', 'specialist_consultation', 'emergency_inpatient'])],
            'requested_exams' => ['nullable', 'array'],
            'requested_exams.*' => ['string', 'max:120'],
            'clinical_summary' => ['required', 'string', 'max:5000'],
            'billing_guarantor' => ['required', Rule::in(['school_foundation', 'bpjs', 'guardian_self'])],
            'escort_name' => ['nullable', 'string', 'max:120'],
            'escort_phone' => ['nullable', 'string', 'max:32'],
            'guardian_consent_given' => ['nullable', 'boolean'],
            'guardian_contacted_name' => ['nullable', 'string', 'max:120'],
            'guardian_contacted_at' => ['nullable', 'date'],
            'consent_channel' => ['nullable', 'string', 'max:64'],
        ];
    }

}
