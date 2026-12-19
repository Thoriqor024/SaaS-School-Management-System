<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['Ringkasan dasbor', 'dashboard.view', 'dashboard'],
            ['Lihat siswa', 'students.view', 'students'],
            ['Kelola siswa', 'students.manage', 'students'],
            ['Lihat pegawai', 'employees.view', 'employees'],
            ['Kelola pegawai', 'employees.manage', 'employees'],
            ['Lihat rekap presensi', 'attendance.view', 'attendance'],
            ['Kelola akun masuk & peran', 'users.manage', 'access'],
            ['Kelola sekolah & cabang', 'schools.manage', 'schools'],
            ['Lihat aset', 'assets.view', 'assets'],
            ['Kelola aset', 'assets.manage', 'assets'],
            ['Lihat transportasi', 'transport.view', 'transport'],
            ['Kelola transportasi', 'transport.manage', 'transport'],
            ['Lihat perpustakaan', 'library.view', 'library'],
            ['Kelola perpustakaan', 'library.manage', 'library'],
            ['Lihat klinik', 'clinic.view', 'clinic'],
            ['Kelola klinik', 'clinic.manage', 'clinic'],
            ['Lihat kafetaria', 'cafeteria.view', 'cafeteria'],
            ['Kelola kafetaria', 'cafeteria.manage', 'cafeteria'],
            ['Lihat monitoring PPDB', 'ppdb.view', 'ppdb'],
            ['Kelola sekolah sasaran & impor PPDB', 'ppdb.manage', 'ppdb'],
            ['Kirim check-in kunjungan PPDB', 'ppdb.visit', 'ppdb'],
            ['Lihat laporan', 'reports.view', 'reports'],
            ['Lihat konsol integrasi', 'integrations.view', 'integrations'],
        ];

        foreach ($permissions as [$name, $slug, $group]) {
            Permission::updateOrCreate(['slug' => $slug], ['name' => $name, 'group' => $group]);
        }

        $all = Permission::pluck('slug')->all();

        $roles = [
            [
                'name' => 'Admin Utama',
                'slug' => 'super_admin',
                'description' => 'Akses penuh ke semua sekolah, cabang, dan modul.',
                'level' => 100,
                'permissions' => $all,
            ],
            [
                'name' => 'Admin Sekolah',
                'slug' => 'school_admin',
                'description' => 'Admin operasional untuk satu sekolah dan semua cabangnya.',
                'level' => 80,
                'permissions' => array_values(array_diff($all, ['schools.manage'])),
            ],
            [
                'name' => 'Manajer SDM',
                'slug' => 'hr_manager',
                'description' => 'Pemilik data induk siswa dan pegawai global.',
                'level' => 70,
                'permissions' => ['dashboard.view', 'students.view', 'students.manage', 'employees.view', 'employees.manage', 'attendance.view', 'users.manage', 'reports.view', 'integrations.view'],
            ],
            [
                'name' => 'Manajer Aset',
                'slug' => 'asset_manager',
                'description' => 'Inventaris fisik, kondisi peralatan, dan lokasi.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'assets.view', 'assets.manage', 'reports.view'],
            ],
            [
                'name' => 'Manajer Transportasi',
                'slug' => 'transport_manager',
                'description' => 'Armada dan pengemudi.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'transport.view', 'transport.manage', 'students.view', 'employees.view', 'reports.view'],
            ],
            [
                'name' => 'Pustakawan',
                'slug' => 'librarian',
                'description' => 'Katalog buku, keanggotaan, dan sirkulasi.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'library.view', 'library.manage', 'students.view', 'employees.view', 'reports.view'],
            ],
            [
                'name' => 'TU',
                'slug' => 'tu',
                'description' => 'Tata Usaha: inventaris fisik, kondisi peralatan, dan lokasi di semua sekolah.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'assets.view', 'assets.manage', 'attendance.view', 'reports.view'],
            ],
            [
                'name' => 'Petugas PPDB',
                'slug' => 'ppdb_officer',
                'description' => 'Petugas lapangan: check-in kunjungan bergeotag untuk sekolah sasaran yang ditugaskan.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'ppdb.view', 'ppdb.visit', 'students.view'],
            ],
            [
                'name' => 'Petugas Klinik',
                'slug' => 'clinic_officer',
                'description' => 'Kunjungan klinik, rekam medis, dan stok obat.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'clinic.view', 'clinic.manage', 'students.view', 'employees.view', 'reports.view'],
            ],
            [
                'name' => 'Manajer Kafetaria',
                'slug' => 'cafeteria_manager',
                'description' => 'Perencanaan menu, catatan makan, dan stok dapur.',
                'level' => 60,
                'permissions' => ['dashboard.view', 'cafeteria.view', 'cafeteria.manage', 'students.view', 'reports.view'],
            ],
            [
                'name' => 'Guru',
                'slug' => 'teacher',
                'description' => 'Akses hanya-baca ke data siswa, perpustakaan, dan klinik.',
                'level' => 30,
                'permissions' => ['dashboard.view', 'students.view', 'library.view', 'clinic.view'],
            ],
        ];

        foreach ($roles as $role) {
            $model = Role::updateOrCreate(
                ['slug' => $role['slug']],
                ['name' => $role['name'], 'description' => $role['description'], 'level' => $role['level'], 'is_system' => true]
            );

            $model->permissions()->sync(Permission::whereIn('slug', $role['permissions'])->pluck('id'));
        }
    }
}
