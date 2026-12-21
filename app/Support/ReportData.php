<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetLoan;
use App\Models\Attendance;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Models\CafeteriaInventoryItem;
use App\Models\CafeteriaStockMovement;
use App\Models\ClinicVisit;
use App\Models\Employee;
use App\Models\LibraryMember;
use App\Models\LibraryVisit;
use App\Models\MealLog;
use App\Models\School;
use App\Models\StaffReport;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Builds the cross-module report payload shared by the web page and the CSV/PDF exports.
 */
class ReportData
{
    public static function build(User $user, ?string $schoolId, ?string $from = null, ?string $to = null): array
    {
        $schools = School::query()
            ->when(! $user->hasGroupScope(), fn ($q) => $q->where('id', $user->school_id))
            ->orderBy('name')->get(['id', 'name', 'code']);

        // Every metric below is confined to the user's scope and the selected filter.
        $scoped = fn ($query) => $query->visibleTo($user)->when($schoolId, fn ($q, $v) => $q->where('school_id', $v));

        $canViewClinic = $user->hasPermission('clinic.view');
        $canManageClinic = $user->hasPermission('clinic.manage');

        $students = $scoped(Student::query());
        $employees = $scoped(Employee::query());
        $attendance = $scoped(Attendance::query());
        $assets = $scoped(Asset::query());
        $visits = $scoped(ClinicVisit::query());
        $meals = $scoped(MealLog::query());

        $schoolRows = $schools->map(fn (School $school) => [
            'id' => $school->id,
            'name' => $school->name,
            'code' => $school->code,
            'students' => Student::where('school_id', $school->id)->where('status', 'active')->count(),
            'employees' => Employee::where('school_id', $school->id)->where('is_active', true)->count(),
            'assets' => (int) Asset::where('school_id', $school->id)->sum('quantity'),
            'books' => (int) Book::where('school_id', $school->id)->sum('total_copies'),
        ]);

        $byGrade = $scoped(Student::query())
            ->selectRaw('grade_level, count(*) as total')->groupBy('grade_level')->orderBy('grade_level')->get()
            ->map(fn ($row) => ['label' => 'Kelas '.($row->grade_level ?: '—'), 'value' => (int) $row->total]);

        $studentsBySchool = Student::query()->visibleTo($user)
            ->selectRaw('school_id, count(*) as total, sum(case when gender = ? then 1 else 0 end) as male, sum(case when gender = ? then 1 else 0 end) as female', ['male', 'female'])
            ->groupBy('school_id')->get()
            ->map(fn ($row) => [
                'school' => $schools->firstWhere('id', $row->school_id)?->name ?? 'Tidak diketahui',
                'total' => (int) $row->total,
                'male' => (int) $row->male,
                'female' => (int) $row->female,
            ]);

        $employeeTypeCounts = $scoped(Employee::query())
            ->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type')
            ->map(fn ($total) => (int) $total);

        // Types from the settings come first. Types that still exist in the data
        // but left the list stay visible, so their people are still counted.
        $employeesByType = collect(SystemSetting::employeeTypes())
            ->merge($employeeTypeCounts->keys())
            ->filter()
            ->unique()
            ->values()
            ->map(fn (string $type) => [
                'type' => $type,
                'label' => match ($type) {
                    'teacher' => 'Guru',
                    'staff' => 'Staf',
                    'general' => 'Umum',
                    default => Str::headline($type),
                },
                'value' => $employeeTypeCounts[$type] ?? 0,
            ]);

        $assetsByCondition = $scoped(Asset::query())
            ->selectRaw('condition, count(*) as total, sum(quantity) as units')->groupBy('condition')->get()
            ->map(fn ($row) => [
                'label' => match ($row->condition) {
                    'good' => 'Baik',
                    'minor_damage' => 'Rusak ringan',
                    'major_damage' => 'Rusak berat',
                    'broken' => 'Rusak',
                    default => str_replace('_', ' ', ucfirst($row->condition)),
                },
                'value' => (int) $row->total,
                'units' => (int) $row->units,
            ]);

        $assetsByCategory = AssetCategory::query()
            ->withCount(['assets' => fn ($q) => $scoped($q)])
            ->orderByDesc('assets_count')->limit(8)->get()
            ->map(fn ($category) => ['label' => $category->name, 'value' => $category->assets_count]);

        $libraryByCategory = BookCategory::query()
            ->withCount(['books' => fn ($q) => $scoped($q)])
            ->orderByDesc('books_count')->limit(8)->get()
            ->map(fn ($category) => ['label' => $category->name, 'value' => $category->books_count]);

        $clinicByDisposition = $canViewClinic
            ? $scoped(ClinicVisit::query())
                ->selectRaw('disposition, count(*) as total')->groupBy('disposition')->get()
                ->map(fn ($row) => [
                    'label' => match ($row->disposition) {
                        'returned_to_class' => 'Kembali ke kelas',
                        'sent_home' => 'Dipulangkan',
                        'referred_to_hospital' => 'Dirujuk ke RS',
                        'observation' => 'Observasi',
                        default => str_replace('_', ' ', ucfirst($row->disposition)),
                    },
                    'value' => (int) $row->total,
                ])
            : collect();

        $topComplaints = $canManageClinic
            ? $scoped(ClinicVisit::query())
                ->selectRaw('complaint, count(*) as total')->groupBy('complaint')->orderByDesc('total')->limit(6)->get()
                ->map(fn ($row) => ['label' => $row->complaint, 'value' => (int) $row->total])
            : collect();

        $mealTrend = collect(range(6, 0))->map(function (int $daysAgo) use ($meals) {
            $day = Carbon::today()->subDays($daysAgo);

            return [
                'label' => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][$day->dayOfWeek],
                'date' => $day->toDateString(),
                'students' => (int) (clone $meals)->whereDate('meal_date', $day)->sum('students_served'),
                'staff' => (int) (clone $meals)->whereDate('meal_date', $day)->sum('staff_served'),
            ];
        });

        // Self attendance across the last week, split the same way as the dashboard.
        $attendanceTrend = collect(range(6, 0))->map(function (int $daysAgo) use ($attendance) {
            $day = Carbon::today()->subDays($daysAgo);
            $base = (clone $attendance)->whereDate('work_date', $day);

            return [
                'label' => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][$day->dayOfWeek],
                'date' => $day->toDateString(),
                'present' => (clone $base)->whereIn('status', ['present', 'remote'])->count(),
                'late' => (clone $base)->where('status', 'late')->count(),
                'leave' => (clone $base)->whereIn('status', ['sick', 'leave', 'holiday'])->count(),
            ];
        });

        $attendanceByStatus = (clone $attendance)
            ->where('work_date', '>=', Carbon::today()->subDays(30)->toDateString())
            ->selectRaw('status, count(*) as total')->groupBy('status')->orderByDesc('total')->get()
            ->map(fn ($row) => [
                'status' => $row->status,
                'label' => match ($row->status) {
                    'present' => 'Hadir',
                    'remote' => 'Daring',
                    'late' => 'Terlambat',
                    'sick' => 'Sakit',
                    'leave' => 'Izin',
                    'holiday' => 'Libur',
                    default => Str::headline($row->status),
                },
                'value' => (int) $row->total,
            ]);

        $libraryByCategorySummary = LibraryMember::query()->visibleTo($user)->count();
        $lowStockItems = CafeteriaInventoryItem::query()->visibleTo($user)
            ->whereColumn('quantity', '<=', 'min_quantity')->count();

        $stockMovements = $scoped(CafeteriaStockMovement::query());
        $cafeteriaStock = [
            'stock_in' => round((float) (clone $stockMovements)->whereIn('type', ['opening', 'in'])->sum('quantity_in'), 2),
            'stock_out' => round((float) (clone $stockMovements)->where('type', 'out')->sum('quantity_out'), 2),
            'opname_variance' => round((float) (clone $stockMovements)->where('type', 'opname')->sum('variance'), 2),
            'opname_count' => (clone $stockMovements)->where('type', 'opname')->count(),
        ];

        // Staff reports: only report managers (super admin, school admin) get the
        // recap, scoped like the report list and filtered by school and date range.
        $staffReports = null;
        if ($user->canManageReports()) {
            $staffScope = StaffReport::query()->visibleTo($user)
                ->when($schoolId, fn ($q, $v) => $q->where('school_id', $v))
                ->when($from, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
                ->when($to, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));

            $statusCounts = (clone $staffScope)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $urgencyCounts = (clone $staffScope)->selectRaw('urgency, count(*) as total')->groupBy('urgency')->pluck('total', 'urgency');

            $staffReports = [
                'total' => (clone $staffScope)->count(),
                'by_status' => collect(StaffReport::STATUSES)->map(fn (string $status) => [
                    'status' => $status,
                    'label' => match ($status) {
                        'baru' => 'Baru',
                        'approval' => 'Disetujui',
                        'ditindaklanjuti' => 'Ditindaklanjuti',
                        default => Str::headline($status),
                    },
                    'value' => (int) ($statusCounts[$status] ?? 0),
                ])->values()->all(),
                'by_urgency' => collect(StaffReport::URGENCIES)->map(fn (string $urgency) => [
                    'urgency' => $urgency,
                    'label' => match ($urgency) {
                        'darurat' => 'Darurat',
                        'segera' => 'Segera',
                        'biasa' => 'Biasa',
                        default => Str::headline($urgency),
                    },
                    'value' => (int) ($urgencyCounts[$urgency] ?? 0),
                ])->values()->all(),
            ];
        }

        return [
            'schools' => $schools,
            'filters' => ['school_id' => $schoolId, 'from' => $from, 'to' => $to],
            'summary' => [
                'students' => (clone $students)->where('status', 'active')->count(),
                'employees' => (clone $employees)->where('is_active', true)->count(),
                'asset_units' => (int) (clone $assets)->sum('quantity'),
                'book_copies' => (int) $scoped(Book::query())->sum('total_copies'),
                'active_loans' => $scoped(BookLoan::query())->whereIn('status', ['borrowed', 'overdue'])->count(),
                'active_asset_loans' => (int) $scoped(AssetLoan::query())->whereIn('status', ['borrowed', 'overdue'])->sum('quantity'),
                'library_visits_this_month' => $scoped(LibraryVisit::query())->whereMonth('visited_at', now()->month)->whereYear('visited_at', now()->year)->count(),
                'clinic_visits_30d' => (clone $visits)->where('visit_date', '>=', Carbon::today()->subDays(30))->count(),
                'meals_served_30d' => (int) (clone $meals)->where('meal_date', '>=', Carbon::today()->subDays(30))
                    ->selectRaw('coalesce(sum(students_served + staff_served + guests_served), 0) as total')->value('total'),
            ],
            'schoolRows' => $schoolRows,
            'byGrade' => $byGrade,
            'studentsBySchool' => $studentsBySchool,
            'employeesByType' => $employeesByType,
            'assetsByCondition' => $assetsByCondition,
            'assetsByCategory' => $assetsByCategory,
            'libraryByCategory' => $libraryByCategory,
            'clinicByDisposition' => $clinicByDisposition,
            'topComplaints' => $topComplaints,
            'canViewClinic' => $canViewClinic,
            'canManageClinic' => $canManageClinic,
            'mealTrend' => $mealTrend,
            'attendanceTrend' => $attendanceTrend,
            'attendanceByStatus' => $attendanceByStatus,
            'cafeteriaStock' => $cafeteriaStock,
            'staffReports' => $staffReports,
            'generatedAt' => now()->toIso8601String(),
            'context' => [
                'school' => $schoolId ? $schools->firstWhere('id', $schoolId)?->name : null,
                'library_members' => $libraryByCategorySummary,
                'low_stock_items' => $lowStockItems,
            ],
        ];
    }
}
