<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesPhotos;
use App\Models\Student;
use App\Support\Csv;
use App\Support\Media;
use App\Support\OptionLists;
use App\Support\StudentRules;
use App\Support\XlsxReader;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentController extends Controller
{
    use HandlesPhotos;

    /** Columns accepted in the student import file, in template order. */
    protected const IMPORT_COLUMNS = [
        'full_name', 'nickname', 'gender', 'nisn', 'nis', 'grade_level', 'classroom',
        'enrollment_year', 'status', 'birth_place', 'birth_date', 'religion', 'blood_type',
        'email', 'phone', 'address', 'guardian_name', 'guardian_relation', 'guardian_phone',
        'guardian_email', 'guardian_occupation', 'notes',
    ];

    protected const IMPORT_ROW_LIMIT = 2000;

    protected const IMPORT_FAILURE_LIMIT = 100;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $students = Student::query()
            ->visibleTo($user)
            ->with(['school:id,name', 'branch:id,name'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%")
                        ->orWhere('classroom', 'like', "%{$search}%")
                        ->orWhere('guardian_name', 'like', "%{$search}%");
                });
            })
            ->when($request->input('school_id'), fn ($q, $v) => $q->where('school_id', $v))
            ->when($request->input('branch_id'), fn ($q, $v) => $q->where('branch_id', $v))
            ->when($request->input('grade_level'), fn ($q, $v) => $q->where('grade_level', $v))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('enrollment_year')
            ->orderBy('classroom')
            ->orderBy('full_name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Student $student) => [
                'id' => $student->id,
                'nisn' => $student->nisn,
                'nis' => $student->nis,
                'full_name' => $student->full_name,
                'gender' => $student->gender,
                'grade_level' => $student->grade_level,
                'classroom' => $student->classroom,
                'status' => $student->status,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'school' => $student->school?->name,
                'branch' => $student->branch?->name,
                'age' => $student->age(),
                'avatar_color' => $student->school?->logo_color,
                'photo_url' => Media::photoUrl($student->photo_path),
            ]);

        return Inertia::render('Students/Index', [
            'students' => $students,
            'filters' => $request->only(['search', 'school_id', 'branch_id', 'grade_level', 'status']),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'gradeLevels' => $this->gradeLevels(),
            'statuses' => ['active', 'inactive', 'graduated', 'transferred'],
            'counts' => [
                'total' => Student::query()->visibleTo($user)->count(),
                'active' => Student::query()->visibleTo($user)->where('status', 'active')->count(),
                'male' => Student::query()->visibleTo($user)->where('gender', 'male')->count(),
                'female' => Student::query()->visibleTo($user)->where('gender', 'female')->count(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Students/Form', [
            'student' => null,
            ...$this->formOptions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $photo = $this->resolvePhoto($request, null, 'photos/students');
        unset($data['photo'], $data['remove_photo']);
        $student = Student::create([...$data, 'photo_path' => $photo]);

        return redirect()->route('students.show', $student)->with('success', $student->full_name.' ditambahkan ke data siswa.');
    }

    public function show(Request $request, Student $student): Response
    {
        abort_unless($this->canAccess($request, $student->school_id), 403);

        $canViewClinic = $request->user()->hasPermission('clinic.view');
        $canManageClinic = $request->user()->hasPermission('clinic.manage');

        $student->load([
            'school:id,name,code', 'branch:id,name',
            'medicalRecord',
            'libraryMembers.loans.book:id,title',
            'clinicVisits' => fn ($q) => $q->latest('visit_date')->limit(5),
        ]);

        $visits = $canViewClinic
            ? $student->clinicVisits->map(fn ($visit) => [
                'id' => $visit->id,
                'visit_date' => $visit->visit_date?->toIso8601String(),
                'complaint' => $canManageClinic ? $visit->complaint : null,
                'diagnosis' => $canManageClinic ? $visit->diagnosis : null,
                'disposition' => $visit->disposition,
            ])
            : collect();

        $loans = $student->libraryMembers->flatMap->loans->map(fn ($loan) => [
            'id' => $loan->id,
            'book' => $loan->book?->title,
            'borrowed_at' => $loan->borrowed_at?->toDateString(),
            'due_at' => $loan->due_at?->toDateString(),
            'status' => $loan->status,
        ])->values();

        return Inertia::render('Students/Show', [
            'student' => [
                ...$student->only([
                    'id', 'nisn', 'nis', 'full_name', 'nickname', 'gender', 'birth_place',
                    'birth_date', 'religion', 'blood_type', 'grade_level', 'classroom',
                    'enrollment_year', 'admission_date', 'status', 'email', 'phone', 'address',
                    'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email',
                    'guardian_occupation', 'notes', 'photo_path',
                ]),
                'age' => $student->age(),
                'school' => $student->school,
                'branch' => $student->branch,
                'medical_record' => $canManageClinic ? $student->medicalRecord : null,
                'photo_url' => Media::photoUrl($student->photo_path),
            ],
            'visits' => $visits,
            'loans' => $loans,
        ]);
    }

    public function edit(Request $request, Student $student): Response
    {
        abort_unless($this->canAccess($request, $student->school_id), 403);

        // The form shows the current photo, so it needs the public URL too.
        $student->setAttribute('photo_url', Media::photoUrl($student->photo_path));

        return Inertia::render('Students/Form', [
            'student' => $student,
            ...$this->formOptions($request),
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        abort_unless($this->canAccess($request, $student->school_id), 403);

        $data = $this->validated($request, $student);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $data['photo_path'] = $this->resolvePhoto($request, $student->photo_path, 'photos/students');
        unset($data['photo'], $data['remove_photo']);
        $student->update($data);

        return redirect()->route('students.show', $student)->with('success', $student->full_name.' sudah diperbarui.');
    }

    public function destroy(Request $request, Student $student): RedirectResponse
    {
        abort_unless($this->canAccess($request, $student->school_id), 403);

        $name = $student->full_name;
        $student->delete();

        return redirect()->route('students.index')->with('success', $name.' dihapus dari data siswa.');
    }

    public function importForm(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Students/Import', [
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'failures' => $request->session()->get('student_import_failures', []),
        ]);
    }

    /**
     * Excel (.xlsx) or CSV import. Each row is validated with the same rules as
     * the student form. Cells are stored as plain text, and the template is
     * written through Csv::write so spreadsheet formulas stay text.
     */
    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $file = $request->file('file');

        try {
            $rows = strtolower($file->getClientOriginalExtension()) === 'xlsx'
                ? XlsxReader::rows($file->getRealPath())
                : $this->readCsvRows($file->getRealPath());
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $header = array_shift($rows);
        $columns = array_map(fn ($value) => strtolower(trim((string) $value)), $header ?: []);
        $missing = array_diff(['full_name', 'gender', 'status'], $columns);

        if ($missing !== []) {
            return back()->with('error', 'File harus memiliki kolom "'.implode('", "', $missing).'". Unduh templat untuk format yang diharapkan.');
        }

        $index = array_flip($columns);
        $rules = Arr::except(StudentRules::rules(), ['school_id', 'branch_id', 'admission_date', 'photo', 'remove_photo']);
        $created = 0;
        $failedCount = 0;
        $failures = [];
        $seenNisn = [];
        $row = 1;
        $truncated = false;

        foreach ($rows as $line) {
            $row++;

            if ($row > self::IMPORT_ROW_LIMIT + 1) {
                $truncated = true;
                break;
            }

            if (implode('', array_map(fn ($value) => trim((string) $value), $line)) === '') {
                continue;
            }

            $value = fn (string $key) => isset($index[$key], $line[$index[$key]])
                ? trim((string) $line[$index[$key]])
                : '';

            $payload = [];
            foreach (self::IMPORT_COLUMNS as $column) {
                $raw = $value($column);
                $payload[$column] = $raw === '' ? null : $raw;
            }

            $payload['birth_date'] = $this->normalizeImportDate($payload['birth_date']);
            $name = trim((string) ($payload['full_name'] ?? ''));
            $nisn = trim((string) ($payload['nisn'] ?? ''));
            $problems = [];

            if ($nisn !== '' && isset($seenNisn[$nisn])) {
                $problems[] = 'NISN sudah dipakai baris lain di file ini.';
            }

            $validator = Validator::make($payload, $rules, StudentRules::messages());

            if ($validator->fails() || $problems !== []) {
                $failedCount++;

                if (count($failures) < self::IMPORT_FAILURE_LIMIT) {
                    $failures[] = [
                        'row' => $row,
                        'name' => $name !== '' ? $name : '(tanpa nama)',
                        'errors' => array_values(array_merge($problems, $validator->errors()->all())),
                    ];
                }

                continue;
            }

            try {
                Student::create([
                    ...$validator->validated(),
                    'school_id' => $data['school_id'],
                    'branch_id' => $data['branch_id'] ?? null,
                ]);

                $created++;

                if ($nisn !== '') {
                    $seenNisn[$nisn] = true;
                }
            } catch (\Throwable) {
                $failedCount++;

                if (count($failures) < self::IMPORT_FAILURE_LIMIT) {
                    $failures[] = [
                        'row' => $row,
                        'name' => $name !== '' ? $name : '(tanpa nama)',
                        'errors' => ['Gagal disimpan.'],
                    ];
                }
            }
        }

        $summary = "Berhasil mengimpor {$created} siswa, {$failedCount} baris gagal.";

        if ($failedCount > count($failures)) {
            $summary .= ' Laporan menampilkan '.count($failures).' baris gagal pertama.';
        }

        if ($truncated) {
            $summary .= ' Dihentikan setelah '.self::IMPORT_ROW_LIMIT.' baris.';
        }

        return back()
            ->with($created > 0 ? 'success' : 'error', $summary)
            ->with('student_import_failures', $failures);
    }

    public function importTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            Csv::write($out, self::IMPORT_COLUMNS);
            Csv::write($out, [
                'Contoh Siswa', '', 'male', '0012345678', '2026001', '7', '7A', '2026', 'active',
                'Bandung', '2013-05-01', 'Islam', 'O', '', '081200000000', '', 'Nama Wali',
                'Ayah', '081200000001', '', 'Wiraswasta', '',
            ]);
            fclose($out);
        }, 'students-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<int, array<int, string|null>> */
    protected function readCsvRows(string $path): array
    {
        $handle = fopen($path, 'r');

        if (! $handle) {
            throw new \RuntimeException('File yang diunggah tidak dapat dibaca.');
        }

        $rows = [];

        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $line;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Excel stores dates as day numbers. Convert those to YYYY-MM-DD; plain
     * text dates pass through for validation.
     */
    protected function normalizeImportDate(?string $value): ?string
    {
        if ($value === null || ! preg_match('/^\d+(\.\d+)?$/', $value)) {
            return $value;
        }

        $days = (float) $value;

        if ($days < 20000 || $days > 60000) {
            return $value;
        }

        return Carbon::create(1899, 12, 30)->addDays((int) $days)->toDateString();
    }

    protected function gradeLevels(): array
    {
        return ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
    }

    protected function formOptions(Request $request): array
    {
        $user = $request->user();

        return [
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'gradeLevels' => $this->gradeLevels(),
            'statuses' => ['active', 'inactive', 'graduated', 'transferred'],
        ];
    }

    protected function validated(Request $request, ?Student $student = null): array
    {
        return $request->validate(StudentRules::rules($student), StudentRules::messages());
    }
}
