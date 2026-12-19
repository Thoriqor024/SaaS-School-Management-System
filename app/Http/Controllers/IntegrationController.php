<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $student = Student::query()->visibleTo($request->user())->first();
        $employee = Employee::query()->visibleTo($request->user())->first();

        return Inertia::render('Settings/Integration', [
            'baseUrl' => rtrim($request->root(), '/'),
            'apiKeyConfigured' => filled(config('services.integration.key')),
            'endpoints' => [
                ['method' => 'GET', 'path' => '/api/v1/schools', 'description' => 'Semua sekolah beserta cabangnya.'],
                ['method' => 'GET', 'path' => '/api/v1/students', 'description' => 'Siswa berhalaman. Filter: school_id, branch_id, status, updated_since.'],
                ['method' => 'GET', 'path' => '/api/v1/students/{uuid}', 'description' => 'Satu catatan siswa untuk pemetaan sistem lama.'],
                ['method' => 'POST', 'path' => '/api/v1/students', 'description' => 'Buat siswa. Wajib: school_id, full_name, gender, status.'],
                ['method' => 'PUT/PATCH', 'path' => '/api/v1/students/{uuid}', 'description' => 'Perbarui siswa; PATCH menggabungkan dengan catatan tersimpan.'],
                ['method' => 'DELETE', 'path' => '/api/v1/students/{uuid}', 'description' => 'Hapus catatan siswa. Mengembalikan 204.'],
                ['method' => 'GET', 'path' => '/api/v1/employees', 'description' => 'Guru, staf, dan pegawai umum berhalaman.'],
                ['method' => 'POST', 'path' => '/api/v1/employees', 'description' => 'Buat pegawai (guru, staf, atau umum).'],
                ['method' => 'PUT/PATCH', 'path' => '/api/v1/employees/{uuid}', 'description' => 'Perbarui catatan pegawai.'],
                ['method' => 'DELETE', 'path' => '/api/v1/employees/{uuid}', 'description' => 'Hapus catatan pegawai. Mengembalikan 204.'],
                ['method' => 'GET', 'path' => '/api/v1/assets', 'description' => 'Cuplikan inventaris dengan kondisi dan lokasi.'],
                ['method' => 'GET', 'path' => '/api/v1/library/loans', 'description' => 'Pinjaman aktif dan historis untuk rekonsiliasi.'],
                ['method' => 'GET', 'path' => '/api/v1/clinic/visits', 'description' => 'Log kunjungan klinik.'],
                ['method' => 'GET', 'path' => '/api/v1/dashboard/summary', 'description' => 'Jumlah pegawai dan ringkasan operasional.'],
            ],
            'studentFields' => $student ? array_keys($student->getAttributes()) : array_values(array_map(fn ($column) => $column['name'], Schema::getColumns('students'))),
            'employeeFields' => $employee ? array_keys($employee->getAttributes()) : array_values(array_map(fn ($column) => $column['name'], Schema::getColumns('employees'))),
            'sampleStudent' => $student ? [
                'id' => $student->id,
                'nisn' => $student->nisn,
                'full_name' => $student->full_name,
                'school_id' => $student->school_id,
                'branch_id' => $student->branch_id,
                'grade_level' => $student->grade_level,
                'status' => $student->status,
                'external_id' => null,
            ] : null,
            'sampleEmployee' => $employee ? [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
                'type' => $employee->type,
                'school_id' => $employee->school_id,
                'branch_id' => $employee->branch_id,
                'external_id' => null,
            ] : null,
        ]);
    }
}
