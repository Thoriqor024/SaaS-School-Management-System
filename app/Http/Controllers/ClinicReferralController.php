<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClinicReferralRequest;
use App\Models\ClinicReferral;
use App\Models\ClinicVisit;
use App\Models\MedicalPractitioner;
use App\Models\ReferralFacility;
use App\Support\Media;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ClinicReferralController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.view'), 403);

        $referrals = ClinicReferral::query()
            ->visibleTo($user)
            ->with(['visit.student:id,full_name', 'visit.employee:id,full_name', 'facility:id,name', 'practitioner:id,name,sip_number'])
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Clinic/Referrals', [
            'referrals' => $referrals,
            'filters' => $request->only(['status']),
            'statuses' => ['pending_departure', 'at_hospital', 'completed_returned'],
            'canManage' => $user->hasPermission('clinic.manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.manage'), 403);

        $visitId = $request->query('visit');

        return Inertia::render('Clinic/ReferralForm', [
            'visit' => $visitId ? ClinicVisit::query()->visibleTo($user)->with(['student:id,full_name', 'employee:id,full_name'])->find($visitId) : null,
            'visits' => ClinicVisit::query()->visibleTo($user)->with(['student:id,full_name', 'employee:id,full_name'])->latest('visit_date')->limit(50)->get(),
            'facilities' => ReferralFacility::query()->visibleTo($user)->where('is_mou_partner', true)->orderBy('name')->get(),
            'practitioners' => MedicalPractitioner::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(StoreClinicReferralRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.manage'), 403);

        $data = $request->validated();

        if (($data['school_id'] ?? null) || ($data['branch_id'] ?? null)) {
            $this->ensureRecordScope($request, $data['school_id'] ?? null, $data['branch_id'] ?? null);
        }

        // Resolve school/branch from the visit, then require every linked
        // record to belong to that same school.
        $visit = ClinicVisit::findOrFail($data['clinic_visit_id']);
        $this->ensureRecordScope($request, $visit->school_id, $visit->branch_id);

        if (($data['school_id'] ?? null) && $data['school_id'] !== $visit->school_id) {
            abort(422, 'Sekolah rujukan harus sama dengan sekolah kunjungan.');
        }

        $practitioner = MedicalPractitioner::query()
            ->whereKey($data['practitioner_id'])
            ->where('school_id', $visit->school_id)
            ->first();

        if (! $practitioner || $practitioner->role_type !== 'partner_doctor' || empty($practitioner->sip_number)) {
            abort(422, 'Dokter penerbit harus partner doctor dengan SIP dari sekolah yang sama.');
        }

        $facility = ReferralFacility::query()
            ->whereKey($data['referral_facility_id'])
            ->where('school_id', $visit->school_id)
            ->first();

        if (! $facility) {
            abort(422, 'Fasilitas rujukan harus berasal dari sekolah yang sama dengan kunjungan.');
        }

        // Serialize number generation per month and take the highest existing
        // number, so concurrent requests never collide or reuse a deleted number.
        $referral = Cache::lock('clinic-referral-number:'.now()->format('Ym'), 10)->block(5, function () use ($visit, $data, $practitioner, $facility) {
            $prefix = 'SR-UKS/'.now()->format('Y/m').'/';

            $highest = ClinicReferral::query()
                ->where('referral_number', 'like', $prefix.'%')
                ->pluck('referral_number')
                ->map(fn ($number) => (int) substr((string) $number, strlen($prefix)))
                ->max() ?? 0;

            return ClinicReferral::create([
                'school_id' => $visit->school_id,
                'branch_id' => $visit->branch_id,
                'clinic_visit_id' => $visit->id,
                'referral_facility_id' => $facility->id,
                'practitioner_id' => $practitioner->id,
                'referral_number' => $prefix.str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT),
                'referral_type' => $data['referral_type'],
                'requested_exams' => $data['requested_exams'] ?? null,
                'clinical_summary' => $data['clinical_summary'],
                'billing_guarantor' => $data['billing_guarantor'],
                'escort_name' => $data['escort_name'] ?? null,
                'escort_phone' => $data['escort_phone'] ?? null,
                'guardian_consent_given' => $data['guardian_consent_given'] ?? false,
                'guardian_contacted_name' => $data['guardian_contacted_name'] ?? null,
                'guardian_contacted_at' => $data['guardian_contacted_at'] ?? null,
                'consent_channel' => $data['consent_channel'] ?? null,
                'status' => 'pending_departure',
            ]);
        });

        return redirect()->route('clinic.referrals.show', $referral)->with('success', 'Surat rujukan dibuat.');
    }

    public function show(Request $request, ClinicReferral $referral): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.view'), 403);
        abort_unless($this->canAccess($request, $referral->school_id), 403);

        $referral->load(['visit.student', 'visit.employee', 'visit.icd10', 'facility', 'practitioner']);

        return Inertia::render('Clinic/ReferralShow', [
            'referral' => $referral,
            'canManage' => $user->hasPermission('clinic.manage'),
        ]);
    }

    public function pdf(Request $request, ClinicReferral $referral)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.view'), 403);
        abort_unless($this->canAccess($request, $referral->school_id), 403);

        $referral->load(['visit.student', 'visit.employee', 'visit.icd10', 'facility', 'practitioner']);

        $verifyUrl = url('/verify/referral/'.$referral->id);

        $pdf = Pdf::loadView('clinic.referral-pdf', [
            'referral' => $referral,
            'qrSvg' => Media::qrSvg($verifyUrl, 120),
            'verifyUrl' => $verifyUrl,
        ])->setPaper('a4');

        return $pdf->download('referral-'.str_replace('/', '-', $referral->referral_number).'.pdf');
    }

    public function recordFeedback(Request $request, ClinicReferral $referral): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.manage'), 403);
        abort_unless($this->canAccess($request, $referral->school_id), 403);

        $data = $request->validate([
            'status' => ['required', 'in:pending_departure,at_hospital,completed_returned'],
            'hospital_feedback_notes' => ['nullable', 'string', 'max:2000'],
            'result_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'post_hospital_disposition' => ['nullable', 'in:normal_activity,uks_isolation,dorm_outpatient_meds,sent_home_sick,no_pe_sports'],
        ]);

        $path = $referral->result_attachment_path;
        if ($request->hasFile('result_file')) {
            $path = $request->file('result_file')->store('clinic-results', 'public');
        }

        $referral->update([
            'status' => $data['status'],
            'hospital_feedback_notes' => $data['hospital_feedback_notes'] ?? $referral->hospital_feedback_notes,
            'result_attachment_path' => $path,
            'post_hospital_disposition' => $data['post_hospital_disposition'] ?? $referral->post_hospital_disposition,
        ]);

        return back()->with('success', 'Hasil rujukan diperbarui.');
    }

    public function verify(Request $request, ClinicReferral $referral)
    {
        // The public page only proves the referral number exists and shows its
        // status. Patient, facility and practitioner data stay private.
        return view('clinic.verify-referral', ['referral' => $referral]);
    }
}
