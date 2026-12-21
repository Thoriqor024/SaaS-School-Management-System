<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesPhotos;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\SystemSetting;
use App\Support\EmployeeRules;
use App\Support\Media;
use App\Support\OptionLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    use HandlesPhotos;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $employees = Employee::query()
            ->visibleTo($user)
            ->with(['school:id,name', 'branch:id,name'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('employee_number', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('position', 'like', "%{$search}%");
                });
            })
            ->when($request->input('school_id'), fn ($q, $v) => $q->where('school_id', $v))
            ->when($request->input('branch_id'), fn ($q, $v) => $q->where('branch_id', $v))
            ->when($request->input('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->input('employment_status'), fn ($q, $v) => $q->where('employment_status', $v))
            ->orderBy('full_name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Employee $employee) => tap($employee, fn (Employee $e) => $e->setAttribute('photo_url', Media::photoUrl($e->photo_path))));

        $countsByType = Employee::query()
            ->visibleTo($user)
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type')
            ->map(fn ($total) => (int) $total);

        // Types from the settings come first. Types that still exist in the data
        // but are no longer in the list stay visible, so their people are counted.
        $types = collect(SystemSetting::employeeTypes())
            ->merge($countsByType->keys())
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'filters' => $request->only(['search', 'school_id', 'branch_id', 'type', 'employment_status']),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'types' => $types,
            'employmentStatuses' => ['permanent', 'contract', 'part_time', 'intern'],
            'counts' => [
                'total' => Employee::query()->visibleTo($user)->count(),
                'by_type' => $countsByType->all(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Employees/Form', [
            'employee' => null,
            ...$this->formOptions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $photo = $this->resolvePhoto($request, null, 'photos/employees');
        unset($data['photo'], $data['remove_photo']);
        $employee = Employee::create([...$data, 'photo_path' => $photo]);

        return redirect()->route('employees.show', $employee)->with('success', $employee->full_name.' ditambahkan ke data pegawai.');
    }

    public function show(Request $request, Employee $employee): Response
    {
        abort_unless($this->canAccess($request, $employee->school_id), 403);

        $canViewClinic = $request->user()->hasPermission('clinic.view');
        $canManageClinic = $request->user()->hasPermission('clinic.manage');

        $employee->load(['school:id,name,code', 'branch:id,name', 'medicalRecord', 'user:id,name,email,employee_id']);

        $visits = $canViewClinic
            ? $employee->clinicVisits()->latest('visit_date')->limit(5)->get()->map(fn ($visit) => [
                'id' => $visit->id,
                'visit_date' => $visit->visit_date?->toIso8601String(),
                'complaint' => $canManageClinic ? $visit->complaint : null,
                'diagnosis' => $canManageClinic ? $visit->diagnosis : null,
                'disposition' => $visit->disposition,
            ])
            : collect();

        // Attendance hangs off the login account, so link it through both keys.
        $attendance = $request->user()->hasPermission('attendance.view')
            ? Attendance::query()
                ->where(fn ($query) => $query
                    ->where('employee_id', $employee->id)
                    ->when($employee->user, fn ($q, $user) => $q->orWhere('user_id', $user->id)))
                ->orderByDesc('work_date')
                ->limit(10)
                ->get()
                ->map(fn (Attendance $row) => [
                    'id' => $row->id,
                    'work_date' => $row->work_date?->toDateString(),
                    'status' => $row->status,
                    'check_in_at' => $row->check_in_at?->toIso8601String(),
                    'check_out_at' => $row->check_out_at?->toIso8601String(),
                    'late_minutes' => $row->late_minutes,
                    'notes' => $row->notes,
                ])
            : collect();

        return Inertia::render('Employees/Show', [
            'attendance' => $attendance,
            'employee' => [
                ...$employee->only([
                    'id', 'employee_number', 'full_name', 'nickname', 'gender', 'birth_place',
                    'birth_date', 'religion', 'marital_status', 'blood_type', 'type', 'position',
                    'department', 'employment_status', 'join_date', 'end_date', 'education_level',
                    'major', 'email', 'phone', 'address', 'notes', 'is_active', 'photo_path',
                ]),
                'school' => $employee->school,
                'branch' => $employee->branch,
                'medical_record' => $canManageClinic ? $employee->medicalRecord : null,
                'login_account' => $employee->user?->only('id', 'name', 'email'),
                'photo_url' => Media::photoUrl($employee->photo_path),
            ],
            'visits' => $visits,
        ]);
    }

    public function edit(Request $request, Employee $employee): Response
    {
        abort_unless($this->canAccess($request, $employee->school_id), 403);

        // The form shows the current photo, so it needs the public URL too.
        $employee->setAttribute('photo_url', Media::photoUrl($employee->photo_path));

        return Inertia::render('Employees/Form', [
            'employee' => $employee,
            ...$this->formOptions($request),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($this->canAccess($request, $employee->school_id), 403);

        $data = $this->validated($request, $employee);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $data['photo_path'] = $this->resolvePhoto($request, $employee->photo_path, 'photos/employees');
        unset($data['photo'], $data['remove_photo']);
        $employee->update($data);

        return redirect()->route('employees.show', $employee)->with('success', $employee->full_name.' sudah diperbarui.');
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($this->canAccess($request, $employee->school_id), 403);

        $name = $employee->full_name;
        $employee->delete();

        return redirect()->route('employees.index')->with('success', $name.' dihapus dari data pegawai.');
    }

    protected function formOptions(Request $request): array
    {
        $user = $request->user();

        return [
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'types' => SystemSetting::employeeTypes(),
            'employmentStatuses' => ['permanent', 'contract', 'part_time', 'intern'],
        ];
    }

    protected function validated(Request $request, ?Employee $employee = null): array
    {
        return $request->validate(EmployeeRules::rules($employee), EmployeeRules::messages());
    }
}
