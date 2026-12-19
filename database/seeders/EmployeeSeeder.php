<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $faker = \Faker\Factory::create('id_ID');

        $templates = [
            ['type' => 'teacher', 'position' => 'Guru Matematika', 'department' => 'Akademik', 'education' => 'S1', 'major' => 'Pendidikan Matematika'],
            ['type' => 'teacher', 'position' => 'Guru Bahasa Indonesia', 'department' => 'Akademik', 'education' => 'S1', 'major' => 'Sastra Indonesia'],
            ['type' => 'teacher', 'position' => 'Guru IPA', 'department' => 'Akademik', 'education' => 'S2', 'major' => 'Biologi'],
            ['type' => 'teacher', 'position' => 'Guru Bahasa Inggris', 'department' => 'Akademik', 'education' => 'S1', 'major' => 'Pendidikan Bahasa Inggris'],
            ['type' => 'staff', 'position' => 'Staf Administrasi', 'department' => 'Administrasi', 'education' => 'D3', 'major' => 'Administrasi Perkantoran'],
            ['type' => 'staff', 'position' => 'Staf Keuangan', 'department' => 'Keuangan', 'education' => 'S1', 'major' => 'Akuntansi'],
            ['type' => 'staff', 'position' => 'Dukungan TI', 'department' => 'Teknologi', 'education' => 'S1', 'major' => 'Sistem Informasi'],
            ['type' => 'general', 'position' => 'Sopir Bus Sekolah', 'department' => 'Operasional', 'education' => 'SMA', 'major' => null],
            ['type' => 'general', 'position' => 'Petugas Keamanan', 'department' => 'Operasional', 'education' => 'SMA', 'major' => null],
            ['type' => 'general', 'position' => 'Petugas Kebersihan', 'department' => 'Operasional', 'education' => 'SMP', 'major' => null],
        ];

        $branches = Branch::with('school')->get();
        $sequence = 1;

        foreach ($branches as $branch) {
            foreach ($templates as $template) {
                $gender = $faker->randomElement(['male', 'female']);
                $name = $faker->firstName($gender).' '.$faker->lastName();

                Employee::updateOrCreate(
                    ['employee_number' => 'EMP-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT)],
                    [
                        'school_id' => $branch->school_id,
                        'branch_id' => $branch->id,
                        'full_name' => $name,
                        'nickname' => explode(' ', $name)[0],
                        'gender' => $gender,
                        'birth_place' => $faker->city(),
                        'birth_date' => $faker->dateTimeBetween('-58 years', '-22 years')->format('Y-m-d'),
                        'religion' => $faker->randomElement(['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha']),
                        'marital_status' => $faker->randomElement(['single', 'married']),
                        'blood_type' => $faker->randomElement(['A', 'B', 'AB', 'O']),
                        'type' => $template['type'],
                        'position' => $template['position'],
                        'department' => $template['department'],
                        'employment_status' => $faker->randomElement(['permanent', 'permanent', 'contract', 'part_time']),
                        'join_date' => $faker->dateTimeBetween('-9 years', '-2 months')->format('Y-m-d'),
                        'education_level' => $template['education'],
                        'major' => $template['major'],
                        'email' => Str::slug($name, '.').'.'.strtolower($branch->code).'@siswahub.test',
                        'phone' => $faker->numerify('08##########'),
                        'address' => $faker->address(),
                        'is_active' => $faker->boolean(95),
                    ]
                );

                $sequence++;
            }
        }

        $school = School::where('code', 'NGS')->firstOrFail();
        $branch = $school->branches()->where('code', 'NGS-MAIN')->firstOrFail();
        $teacher = Employee::where('school_id', $school->id)->where('type', 'teacher')->first();

        $accounts = [
            ['name' => 'Ahmad Fauzi', 'email' => 'admin@siswahub.test', 'role' => 'super_admin', 'job' => 'Administrator Sistem', 'school' => null, 'branch' => null, 'employee' => null],
            ['name' => 'Dewi Lestari', 'email' => 'principal@siswahub.test', 'role' => 'school_admin', 'job' => 'Kepala Sekolah', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Rina Puspita', 'email' => 'hr@siswahub.test', 'role' => 'hr_manager', 'job' => 'Manajer SDM', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Yoga Pratama', 'email' => 'assets@siswahub.test', 'role' => 'asset_manager', 'job' => 'Manajer Aset', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Maya Anggraini', 'email' => 'library@siswahub.test', 'role' => 'librarian', 'job' => 'Kepala Pustakawan', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Nadia Safitri', 'email' => 'clinic@siswahub.test', 'role' => 'clinic_officer', 'job' => 'Perawat Sekolah', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Joko Susilo', 'email' => 'transport@siswahub.test', 'role' => 'transport_manager', 'job' => 'Koordinator Transportasi', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Sari Wulandari', 'email' => 'cafeteria@siswahub.test', 'role' => 'cafeteria_manager', 'job' => 'Manajer Kafetaria', 'school' => $school, 'branch' => $branch, 'employee' => null],
            ['name' => 'Budi Setiawan', 'email' => 'teacher@siswahub.test', 'role' => 'teacher', 'job' => 'Guru Matematika', 'school' => $school, 'branch' => $branch, 'employee' => $teacher],
        ];

        foreach ($accounts as $account) {
            $user = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make('password'),
                    'job_title' => $account['job'],
                    'school_id' => $account['school']?->id,
                    'branch_id' => $account['branch']?->id,
                    'employee_id' => $account['employee']?->id,
                    'phone' => $faker->numerify('08##########'),
                    'avatar_color' => $faker->randomElement(['indigo', 'sky', 'emerald', 'amber', 'rose', 'violet']),
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );

            $role = Role::where('slug', $account['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }
        }
    }
}
