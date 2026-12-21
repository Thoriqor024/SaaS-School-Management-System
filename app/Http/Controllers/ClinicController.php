<?php

namespace App\Http\Controllers;

use App\Models\MedicalPractitioner;
use App\Models\ReferralFacility;
use App\Models\Icd10Code;
use App\Models\ClinicReferral;
use App\Models\ClinicVisit;
use App\Models\Immunization;
use App\Models\Employee;
use App\Models\MedicalRecord;
use App\Models\Medicine;
use App\Models\MedicineDispense;
use App\Models\Student;
use App\Support\OptionLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClinicController extends Controller
{
    public function visits(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $visits = ClinicVisit::query()
            ->visibleTo($user)
            ->with(['student:id,full_name,classroom', 'employee:id,full_name,position', 'attendant:id,full_name'])
            ->withCount('dispenses')
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('complaint', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"))
                    ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$search}%"));
            }))
            ->when($request->input('date'), fn ($q, $v) => $q->whereDate('visit_date', $v))
            ->when($request->input('disposition'), fn ($q, $v) => $q->where('disposition', $v))
            ->when($request->input('patient_type'), fn ($q, $v) => $q->where('patient_type', $v))
            ->latest('visit_date')
            ->paginate(10)
            ->withQueryString()
            ->through(function (ClinicVisit $visit) use ($user) {
                $clinical = $user->hasPermission('clinic.manage');

                return [
                    'id' => $visit->id,
                    'patient' => $visit->displayName(),
                    'patient_type' => $visit->patient_type,
                    'classroom' => $visit->student?->classroom,
                    'visit_date' => $visit->visit_date?->toIso8601String(),
                    'complaint' => $clinical ? $visit->complaint : null,
                    'diagnosis' => $clinical ? $visit->diagnosis : null,
                    'temperature' => $clinical && $visit->temperature !== null ? (float) $visit->temperature : null,
                    'disposition' => $visit->disposition,
                    'is_finalized' => $visit->is_finalized,
                    'attendant' => $visit->attendant?->full_name,
                    'medicines' => $visit->dispenses_count,
                ];
            });

        $base = ClinicVisit::query()->visibleTo($user);

        return Inertia::render('Clinic/Visits', [
            'visits' => $visits,
            'medicines' => Medicine::query()->visibleTo($user)->where('stock', '>', 0)->orderBy('name')->get(['id', 'name', 'unit', 'stock']),
            'filters' => $request->only(['search', 'date', 'disposition', 'patient_type']),
            'dispositions' => ['returned_to_class', 'sent_home', 'referred_to_hospital', 'observation'],
            'counts' => [
                'today' => (clone $base)->whereDate('visit_date', Carbon::today())->count(),
                'week' => (clone $base)->where('visit_date', '>=', Carbon::today()->subDays(7))->count(),
                'month' => (clone $base)->whereMonth('visit_date', Carbon::today()->month)->count(),
                'referred' => (clone $base)->where('disposition', 'referred_to_hospital')->count(),
            ],
        ]);
    }

    public function createVisit(Request $request): Response
    {
        return Inertia::render('Clinic/VisitForm', [
            'visit' => null,
            ...$this->visitOptions($request),
        ]);
    }

    public function storeVisit(Request $request): RedirectResponse
    {
        $data = $this->validateVisit($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        ClinicVisit::create($data);

        return redirect()->route('clinic.visits.index')->with('success', 'Kunjungan klinik dicatat.');
    }

    public function editVisit(Request $request, ClinicVisit $visit): Response
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);

        $visit->load('addendums.user');

        return Inertia::render('Clinic/VisitForm', [
            'visit' => [
                ...$visit->only([
                    'id', 'school_id', 'branch_id', 'patient_type', 'student_id', 'employee_id',
                    'visit_date', 'complaint', 'temperature', 'blood_pressure', 'pulse', 'weight',
                    'height', 'diagnosis', 'treatment', 'disposition', 'attended_by_employee_id',
                    'follow_up_date', 'notes', 'practitioner_id', 'icd10_id', 'subjective',
                    'objective', 'assessment_notes', 'plan', 'is_finalized', 'finalized_at',
                ]),
                'visit_date' => $visit->visit_date?->format('Y-m-d\TH:i'),
                'follow_up_date' => $visit->follow_up_date?->toDateString(),
                'addendums' => $visit->addendums->map(fn ($a) => [
                    'id' => $a->id,
                    'notes' => $a->notes,
                    'user' => $a->user?->name,
                    'created_at' => $a->created_at?->toDateTimeString(),
                ]),
                'dispenses' => $visit->dispenses()->with('medicine:id,name,unit')->get()->map(fn ($d) => [
                    'id' => $d->id,
                    'medicine' => $d->medicine?->name,
                    'unit' => $d->medicine?->unit,
                    'quantity' => $d->quantity,
                    'dosage' => $d->dosage_instructions,
                    'dispensed_at' => $d->dispensed_at?->toIso8601String(),
                ]),
            ],
            ...$this->visitOptions($request),
        ]);
    }

    public function updateVisit(Request $request, ClinicVisit $visit): RedirectResponse
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_if($visit->is_finalized, 403, 'Rekam medis sudah dikunci.');

        $data = $this->validateVisit($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $visit->update($data);

        return redirect()->route('clinic.visits.index')->with('success', 'Kunjungan klinik diperbarui.');
    }

    public function destroyVisit(Request $request, ClinicVisit $visit): RedirectResponse
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_if($visit->is_finalized, 403, 'Rekam medis sudah dikunci.');

        DB::transaction(function () use ($visit) {
            foreach ($visit->dispenses()->with('medicine')->get() as $dispense) {
                $dispense->medicine?->increment('stock', $dispense->quantity);
            }
            $visit->delete();
        });

        return redirect()->route('clinic.visits.index')->with('success', 'Kunjungan klinik dihapus dan stok obat dikembalikan.');
    }

    public function dispense(Request $request, ClinicVisit $visit): RedirectResponse
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_if($visit->is_finalized, 403, 'Rekam medis sudah dikunci.');

        $data = $request->validate([
            'medicine_id' => ['required', 'uuid', 'exists:medicines,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'dosage_instructions' => ['nullable', 'string', 'max:255'],
        ]);

        $medicine = Medicine::findOrFail($data['medicine_id']);
        $this->ensureRecordScope($request, $medicine->school_id);

        // Lock the medicine row so two dispenses cannot take the same stock.
        $error = DB::transaction(function () use ($visit, $medicine, $data) {
            $locked = Medicine::query()->whereKey($medicine->id)->lockForUpdate()->firstOrFail();

            if ($locked->stock < $data['quantity']) {
                return 'Stok '.$locked->name.' tidak mencukupi.';
            }

            MedicineDispense::create([
                'clinic_visit_id' => $visit->id,
                'medicine_id' => $locked->id,
                'quantity' => $data['quantity'],
                'dosage_instructions' => $data['dosage_instructions'] ?? null,
                'dispensed_at' => now(),
            ]);

            $locked->decrement('stock', $data['quantity']);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Obat diberikan kepada pasien.');
    }

    public function medicines(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $medicines = Medicine::query()
            ->visibleTo($user)
            ->with('branch:id,name')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($request->input('low_stock'), fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('name')
            ->get()
            ->map(fn (Medicine $medicine) => [
                ...$medicine->only(['id', 'school_id', 'branch_id', 'name', 'category', 'unit', 'stock', 'min_stock', 'expiry_date', 'batch_number', 'notes']),
                'branch' => $medicine->branch?->name,
                'is_low_stock' => $medicine->isLowStock(),
                'is_expired' => $medicine->expiry_date?->isPast() ?? false,
            ]);

        $base = Medicine::query()->visibleTo($user);

        return Inertia::render('Clinic/Medicines', [
            'medicines' => $medicines,
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['search', 'low_stock']),
            'counts' => [
                'total' => (clone $base)->count(),
                'low_stock' => (clone $base)->whereColumn('stock', '<=', 'min_stock')->count(),
                'out_of_stock' => (clone $base)->where('stock', '<=', 0)->count(),
                'expiring' => (clone $base)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', Carbon::today()->addDays(60))->count(),
            ],
        ]);
    }

    public function storeMedicine(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['analgesic', 'antibiotic', 'antihistamine', 'vitamin', 'first_aid', 'other'])],
            'unit' => ['required', 'string', 'max:24'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'expiry_date' => ['nullable', 'date'],
            'batch_number' => ['nullable', 'string', 'max:48'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        Medicine::create($data);

        return back()->with('success', $data['name'].' ditambahkan ke inventaris klinik.');
    }

    public function updateMedicine(Request $request, Medicine $medicine): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['analgesic', 'antibiotic', 'antihistamine', 'vitamin', 'first_aid', 'other'])],
            'unit' => ['required', 'string', 'max:24'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'expiry_date' => ['nullable', 'date'],
            'batch_number' => ['nullable', 'string', 'max:48'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $medicine->update($data);

        return back()->with('success', $medicine->name.' sudah diperbarui.');
    }

    public function destroyMedicine(Request $request, Medicine $medicine): RedirectResponse
    {
        abort_unless($this->canAccess($request, $medicine->school_id), 403);

        $medicine->delete();

        return back()->with('success', 'Obat dihapus dari inventaris.');
    }

    public function records(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $records = MedicalRecord::query()
            ->visibleTo($user)
            ->with(['student:id,full_name,classroom,nisn', 'employee:id,full_name,position', 'branch:id,name'])
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('allergies', 'like', "%{$search}%")
                    ->orWhere('chronic_conditions', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"))
                    ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$search}%"));
            }))
            ->when($request->input('patient_type'), fn ($q, $v) => $q->where('patient_type', $v))
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (MedicalRecord $record) => [
                'id' => $record->id,
                'patient' => $record->displayName(),
                'patient_type' => $record->patient_type,
                'student_id' => $record->student_id,
                'employee_id' => $record->employee_id,
                'classroom' => $record->student?->classroom,
                'blood_type' => $record->blood_type,
                'allergies' => $record->allergies,
                'chronic_conditions' => $record->chronic_conditions,
                'emergency_contact_name' => $record->emergency_contact_name,
                'emergency_contact_phone' => $record->emergency_contact_phone,
                'last_checkup_at' => $record->last_checkup_at?->toDateString(),
                'school_id' => $record->school_id,
                'branch_id' => $record->branch_id,
            ]);

        $base = MedicalRecord::query()->visibleTo($user);

        return Inertia::render('Clinic/Records', [
            'records' => $records,
            'students' => OptionLists::students($user),
            'employees' => OptionLists::employees($user),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['search', 'patient_type']),
            'counts' => [
                'total' => (clone $base)->count(),
                'students' => (clone $base)->where('patient_type', 'student')->count(),
                'employees' => (clone $base)->where('patient_type', 'employee')->count(),
                'with_allergies' => (clone $base)->whereNotNull('allergies')->where('allergies', '!=', '')->count(),
            ],
        ]);
    }

    public function storeRecord(Request $request): RedirectResponse
    {
        $schoolId = $request->input('school_id');
        $patientType = $request->input('patient_type');

        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'patient_type' => ['required', Rule::in(['student', 'employee'])],
            'student_id' => [
                Rule::requiredIf(fn () => $patientType === 'student'),
                'nullable', 'uuid',
                Rule::exists('students', 'id')->where('school_id', $schoolId),
            ],
            'employee_id' => [
                Rule::requiredIf(fn () => $patientType === 'employee'),
                'nullable', 'uuid',
                Rule::exists('employees', 'id')->where('school_id', $schoolId),
            ],
            'blood_type' => ['nullable', 'string', 'max:8'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'chronic_conditions' => ['nullable', 'string', 'max:1000'],
            'current_medications' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:32'],
            'insurance_provider' => ['nullable', 'string', 'max:80'],
            'insurance_number' => ['nullable', 'string', 'max:48'],
            'last_checkup_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $personId = $data['patient_type'] === 'student' ? ($data['student_id'] ?? null) : ($data['employee_id'] ?? null);

        if (! $personId) {
            return back()->with('error', 'Pilih pasien untuk rekam medis ini.');
        }

        $existing = MedicalRecord::where('patient_type', $data['patient_type'])
            ->when($data['patient_type'] === 'student', fn ($q) => $q->where('student_id', $personId))
            ->when($data['patient_type'] === 'employee', fn ($q) => $q->where('employee_id', $personId))
            ->first();

        if ($existing) {
            return back()->with('error', 'Orang ini sudah memiliki rekam medis. Ubah rekam yang ada.');
        }

        MedicalRecord::create($data);

        return back()->with('success', 'Rekam medis dibuat.');
    }

    public function updateRecord(Request $request, MedicalRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'blood_type' => ['nullable', 'string', 'max:8'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'chronic_conditions' => ['nullable', 'string', 'max:1000'],
            'current_medications' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:32'],
            'insurance_provider' => ['nullable', 'string', 'max:80'],
            'insurance_number' => ['nullable', 'string', 'max:48'],
            'last_checkup_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->ensureRecordScope($request, $record->school_id);

        $record->update($data);

        return back()->with('success', 'Rekam medis diperbarui.');
    }

    public function destroyRecord(Request $request, MedicalRecord $record): RedirectResponse
    {
        abort_unless($this->canAccess($request, $record->school_id), 403);

        $record->delete();

        return back()->with('success', 'Rekam medis dihapus.');
    }

    public function finalizeVisit(Request $request, ClinicVisit $visit): RedirectResponse
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_unless($request->user()->hasPermission('clinic.manage'), 403);

        if (! $visit->is_finalized) {
            $visit->update(['is_finalized' => true, 'finalized_at' => now()]);
        }

        return back()->with('success', 'Rekam medis dikunci.');
    }

    public function addendum(Request $request, ClinicVisit $visit): RedirectResponse
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_unless($request->user()->hasPermission('clinic.manage'), 403);

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:5000'],
        ]);

        \App\Models\ClinicVisitAddendum::create([
            'clinic_visit_id' => $visit->id,
            'user_id' => $request->user()->id,
            'notes' => $data['notes'],
        ]);

        return back()->with('success', 'Adendum ditambahkan.');
    }

    public function practitioners(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.view'), 403);

        $practitioners = MedicalPractitioner::query()
            ->visibleTo($user)
            ->with('employee:id,full_name')
            ->orderBy('name')
            ->get();

        return Inertia::render('Clinic/Practitioners', [
            'practitioners' => $practitioners,
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'employees' => OptionLists::employees($user),
            'canManage' => $user->hasPermission('clinic.manage'),
        ]);
    }

    public function facilities(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('clinic.view'), 403);

        $facilities = ReferralFacility::query()
            ->visibleTo($user)
            ->orderBy('name')
            ->get();

        return Inertia::render('Clinic/Facilities', [
            'facilities' => $facilities,
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'canManage' => $user->hasPermission('clinic.manage'),
        ]);
    }

    public function storePractitioner(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'employee_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'name' => ['required', 'string', 'max:120'],
            'role_type' => ['required', Rule::in(['partner_doctor', 'uks_nurse'])],
            'specialization' => ['nullable', 'string', 'max:120'],
            'sip_number' => ['nullable', 'string', 'max:64', 'required_if:role_type,partner_doctor'],
            'partner_hospital_name' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        MedicalPractitioner::create($data);

        return back()->with('success', 'Dokter / perawat UKS ditambahkan.');
    }

    public function updatePractitioner(Request $request, MedicalPractitioner $practitioner): RedirectResponse
    {
        abort_unless($this->canAccess($request, $practitioner->school_id), 403);

        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'employee_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'name' => ['required', 'string', 'max:120'],
            'role_type' => ['required', Rule::in(['partner_doctor', 'uks_nurse'])],
            'specialization' => ['nullable', 'string', 'max:120'],
            'sip_number' => ['nullable', 'string', 'max:64', 'required_if:role_type,partner_doctor'],
            'partner_hospital_name' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $data['is_active'] = (bool) ($data['is_active'] ?? $practitioner->is_active);

        $practitioner->update($data);

        return back()->with('success', 'Data dokter / perawat UKS diperbarui.');
    }

    public function destroyPractitioner(Request $request, MedicalPractitioner $practitioner): RedirectResponse
    {
        abort_unless($this->canAccess($request, $practitioner->school_id), 403);

        $practitioner->delete();

        return back()->with('success', 'Dokter / perawat UKS dihapus.');
    }

    public function storeFacility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:160'],
            'facility_code' => ['nullable', 'string', 'max:48'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_mou_partner' => ['nullable', 'boolean'],
            'available_services' => ['nullable', 'array'],
            'available_services.*' => ['string', 'max:64'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $data['is_mou_partner'] = (bool) ($data['is_mou_partner'] ?? false);

        ReferralFacility::create($data);

        return back()->with('success', 'RS / klinik mitra ditambahkan.');
    }

    public function updateFacility(Request $request, ReferralFacility $facility): RedirectResponse
    {
        abort_unless($this->canAccess($request, $facility->school_id), 403);

        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:160'],
            'facility_code' => ['nullable', 'string', 'max:48'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_mou_partner' => ['nullable', 'boolean'],
            'available_services' => ['nullable', 'array'],
            'available_services.*' => ['string', 'max:64'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $data['is_mou_partner'] = (bool) ($data['is_mou_partner'] ?? $facility->is_mou_partner);

        $facility->update($data);

        return back()->with('success', 'RS / klinik mitra diperbarui.');
    }

    public function destroyFacility(Request $request, ReferralFacility $facility): RedirectResponse
    {
        abort_unless($this->canAccess($request, $facility->school_id), 403);

        $facility->delete();

        return back()->with('success', 'RS / klinik mitra dihapus.');
    }

    protected function visitOptions(Request $request): array
    {
        $user = $request->user();

        return [
            'students' => OptionLists::students($user),
            'employees' => OptionLists::employees($user),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'attendants' => OptionLists::employees($user),
            'practitioners' => \App\Models\MedicalPractitioner::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(),
            'icd10s' => \App\Models\Icd10Code::query()->orderBy('code')->get(),
            'dispositions' => ['returned_to_class', 'sent_home', 'referred_to_hospital', 'observation'],
        ];
    }

    protected function validateVisit(Request $request): array
    {
        $schoolId = $request->input('school_id');
        $patientType = $request->input('patient_type');

        return $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'patient_type' => ['required', Rule::in(['student', 'employee'])],
            'student_id' => [
                Rule::requiredIf(fn () => $patientType === 'student'),
                'nullable', 'uuid',
                Rule::exists('students', 'id')->where('school_id', $schoolId),
            ],
            'employee_id' => [
                Rule::requiredIf(fn () => $patientType === 'employee'),
                'nullable', 'uuid',
                Rule::exists('employees', 'id')->where('school_id', $schoolId),
            ],
            'visit_date' => ['required', 'date'],
            'complaint' => ['required', 'string', 'max:255'],
            'temperature' => ['nullable', 'numeric', 'between:30,45'],
            'blood_pressure' => ['nullable', 'string', 'max:16'],
            'pulse' => ['nullable', 'integer', 'min:20', 'max:250'],
            'weight' => ['nullable', 'numeric', 'min:1', 'max:400'],
            'height' => ['nullable', 'numeric', 'min:20', 'max:300'],
            'diagnosis' => ['nullable', 'string', 'max:1000'],
            'treatment' => ['nullable', 'string', 'max:1000'],
            'practitioner_id' => ['nullable', 'uuid', Rule::exists('medical_practitioners', 'id')->where('school_id', $schoolId)],
            'icd10_id' => ['nullable', 'uuid', 'exists:icd10_codes,id'],
            'subjective' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'assessment_notes' => ['nullable', 'string', 'max:5000'],
            'plan' => ['nullable', 'string', 'max:5000'],
            'disposition' => ['required', Rule::in(['returned_to_class', 'sent_home', 'referred_to_hospital', 'observation'])],
            'attended_by_employee_id' => ['nullable', 'uuid', Rule::exists('employees', 'id')->where('school_id', $schoolId)],
            'follow_up_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    public function immunizations(Request $request): Response
    {
        $user = $request->user();

        $records = Immunization::query()
            ->visibleTo($user)
            ->with(['student:id,full_name,classroom', 'employee:id,full_name,position', 'branch:id,name', 'administeredBy:id,full_name'])
            ->latest('administered_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Immunization $record) => [
                'id' => $record->id,
                'patient' => $record->displayName(),
                'patient_type' => $record->patient_type,
                'student_id' => $record->student_id,
                'employee_id' => $record->employee_id,
                'vaccine_name' => $record->vaccine_name,
                'dose_number' => $record->dose_number,
                'administered_at' => $record->administered_at?->toDateString(),
                'administered_by' => $record->administeredBy?->full_name,
                'lot_number' => $record->lot_number,
                'expiry_date' => $record->expiry_date?->toDateString(),
                'next_due_date' => $record->next_due_date?->toDateString(),
                'notes' => $record->notes,
                'school_id' => $record->school_id,
                'branch_id' => $record->branch_id,
            ]);

        return Inertia::render('Clinic/Immunizations', [
            'records' => $records,
            'students' => OptionLists::students($user),
            'employees' => OptionLists::employees($user),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
        ]);
    }

    public function storeImmunization(Request $request): RedirectResponse
    {
        $schoolId = $request->input('school_id');
        $patientType = $request->input('patient_type');

        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'patient_type' => ['required', Rule::in(['student', 'employee'])],
            'student_id' => [
                Rule::requiredIf(fn () => $patientType === 'student'),
                'nullable', 'uuid',
                Rule::exists('students', 'id')->where('school_id', $schoolId),
            ],
            'employee_id' => [
                Rule::requiredIf(fn () => $patientType === 'employee'),
                'nullable', 'uuid',
                Rule::exists('employees', 'id')->where('school_id', $schoolId),
            ],
            'vaccine_name' => ['required', 'string', 'max:120'],
            'dose_number' => ['nullable', 'integer', 'min:1', 'max:20'],
            'administered_at' => ['required', 'date'],
            'administered_by_employee_id' => ['nullable', 'uuid', Rule::exists('employees', 'id')->where('school_id', $schoolId)],
            'lot_number' => ['nullable', 'string', 'max:80'],
            'expiry_date' => ['nullable', 'date'],
            'next_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $personId = $data['patient_type'] === 'student' ? ($data['student_id'] ?? null) : ($data['employee_id'] ?? null);
        if (! $personId) {
            return back()->with('error', 'Pilih pasien untuk catatan imunisasi.');
        }

        Immunization::create($data);

        return back()->with('success', 'Catatan imunisasi dibuat.');
    }

    public function updateImmunization(Request $request, Immunization $immunization): RedirectResponse
    {
        $this->ensureRecordScope($request, $immunization->school_id);

        $data = $request->validate([
            'vaccine_name' => ['required', 'string', 'max:120'],
            'dose_number' => ['nullable', 'integer', 'min:1', 'max:20'],
            'administered_at' => ['required', 'date'],
            'administered_by_employee_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'lot_number' => ['nullable', 'string', 'max:80'],
            'expiry_date' => ['nullable', 'date'],
            'next_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $immunization->update($data);

        return back()->with('success', 'Catatan imunisasi diperbarui.');
    }

    public function destroyImmunization(Request $request, Immunization $immunization): RedirectResponse
    {
        abort_unless($this->canAccess($request, $immunization->school_id), 403);
        $immunization->delete();

        return back()->with('success', 'Catatan imunisasi dihapus.');
    }

}
