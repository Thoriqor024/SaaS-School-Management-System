<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'dashboard.view' => 'Ringkasan dasbor',
            'students.view' => 'Lihat siswa',
            'students.manage' => 'Kelola siswa',
            'employees.view' => 'Lihat pegawai',
            'employees.manage' => 'Kelola pegawai',
            'attendance.view' => 'Lihat rekap presensi',
            'users.manage' => 'Kelola akun masuk & peran',
            'schools.manage' => 'Kelola sekolah & cabang',
            'assets.view' => 'Lihat aset',
            'assets.manage' => 'Kelola aset',
            'transport.view' => 'Lihat transportasi',
            'transport.manage' => 'Kelola transportasi',
            'library.view' => 'Lihat perpustakaan',
            'library.manage' => 'Kelola perpustakaan',
            'clinic.view' => 'Lihat klinik',
            'clinic.manage' => 'Kelola klinik',
            'cafeteria.view' => 'Lihat kafetaria',
            'cafeteria.manage' => 'Kelola kafetaria',
            'ppdb.view' => 'Lihat monitoring PPDB',
            'ppdb.manage' => 'Kelola sekolah sasaran & impor PPDB',
            'ppdb.visit' => 'Kirim check-in kunjungan PPDB',
            'reports.view' => 'Lihat laporan',
            'integrations.view' => 'Lihat konsol integrasi',
        ];

        foreach ($permissions as $slug => $name) {
            DB::table('permissions')->where('slug', $slug)->update(['name' => $name]);
        }

        $roles = [
            'super_admin' => ['Admin Utama', 'Akses penuh ke semua sekolah, cabang, dan modul.'],
            'school_admin' => ['Admin Sekolah', 'Admin operasional untuk satu sekolah dan semua cabangnya.'],
            'hr_manager' => ['Manajer SDM', 'Pemilik data induk siswa dan pegawai global.'],
            'asset_manager' => ['Manajer Aset', 'Inventaris fisik, kondisi peralatan, dan lokasi.'],
            'transport_manager' => ['Manajer Transportasi', 'Armada dan pengemudi.'],
            'librarian' => ['Pustakawan', 'Katalog buku, keanggotaan, dan sirkulasi.'],
            'tu' => ['TU', 'Tata Usaha: inventaris fisik, kondisi peralatan, dan lokasi di semua sekolah.'],
            'ppdb_officer' => ['Petugas PPDB', 'Petugas lapangan: check-in kunjungan bergeotag untuk sekolah sasaran yang ditugaskan.'],
            'clinic_officer' => ['Petugas Klinik', 'Kunjungan klinik, rekam medis, dan stok obat.'],
            'cafeteria_manager' => ['Manajer Kafetaria', 'Perencanaan menu, catatan makan, dan stok dapur.'],
            'teacher' => ['Guru', 'Akses hanya-baca ke data siswa, perpustakaan, dan klinik.'],
        ];

        foreach ($roles as $slug => [$name, $description]) {
            DB::table('roles')->where('slug', $slug)->update([
                'name' => $name,
                'description' => $description,
            ]);
        }
    }

    public function down(): void
    {
        // Label lama tidak dikembalikan karena hanya bersifat tampilan.
    }
};
