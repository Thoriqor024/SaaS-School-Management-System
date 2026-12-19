<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kategori aset (kode dan nilai kind tidak diubah).
        $assetCategories = [
            'IT' => ['IT & Komputer', 'Laptop, desktop, proyektor, dan perangkat jaringan.'],
            'FURN' => ['Perabot Kelas', 'Meja, kursi, papan tulis, dan lemari siswa.'],
            'LAB' => ['Peralatan Laboratorium', 'Instrumen lab sains dan perlengkapan keselamatan.'],
            'SPT' => ['Peralatan Olahraga', 'Bola, net, matras, dan perlengkapan atletik.'],
            'SUP' => ['Perlengkapan Kantor', 'Kertas, alat tulis, dan habis pakai printer.'],
            'CLN' => ['Perlengkapan Kebersihan', 'Deterjen, disinfektan, dan alat kebersihan.'],
            'LIB' => ['Aset Perpustakaan', 'Rak, meja baca, dan terminal katalog.'],
            'CAF' => ['Dapur & Kafetaria', 'Peralatan masak, nampan, dan alat saji.'],
        ];

        foreach ($assetCategories as $code => [$name, $description]) {
            DB::table('asset_categories')->where('code', $code)->update([
                'name' => $name,
                'description' => $description,
            ]);
        }

        // Nama, satuan, dan lokasi aset hasil seed.
        $assets = [
            'Student Laptop' => ['Laptop Siswa', 'unit'],
            'Classroom Projector' => ['Proyektor Kelas', 'unit'],
            'Network Switch 24-port' => ['Switch Jaringan 24-port', 'unit'],
            'Desktop Computer (Lab)' => ['Komputer Desktop (Lab)', 'unit'],
            'Student Desk' => ['Meja Siswa', 'unit'],
            'Student Chair' => ['Kursi Siswa', 'unit'],
            'Teacher Desk' => ['Meja Guru', 'unit'],
            'Whiteboard 120x240' => ['Papan Tulis 120x240', 'unit'],
            'Microscope' => ['Mikroskop', 'unit'],
            'Bunsen Burner' => ['Pembakar Bunsen', 'unit'],
            'Safety Goggles' => ['Kacamata Pelindung', 'unit'],
            'Basketball' => ['Bola Basket', 'unit'],
            'Volleyball Net' => ['Net Bola Voli', 'unit'],
            'Athletics Mat' => ['Matras Atletik', 'unit'],
            'A4 Paper Ream' => ['Rim Kertas A4', 'rim'],
            'Whiteboard Marker' => ['Spidol Papan Tulis', 'buah'],
            'Printer Toner' => ['Toner Printer', 'kartrid'],
            'Floor Cleaner 5L' => ['Pembersih Lantai 5L', 'botol'],
            'Hand Sanitiser 1L' => ['Hand Sanitizer 1L', 'botol'],
            'Library Reading Table' => ['Meja Baca Perpustakaan', 'unit'],
            'Book Shelf' => ['Rak Buku', 'unit'],
            'Stainless Cooking Pot' => ['Panci Masak Stainless', 'unit'],
            'Food Tray' => ['Nampan Makan', 'unit'],
            'Dish Rack' => ['Rak Piring', 'unit'],
        ];

        foreach ($assets as $oldName => [$newName, $unit]) {
            DB::table('assets')->where('name', $oldName)->update([
                'name' => $newName,
                'unit' => $unit,
            ]);
        }

        $assetUnits = ['ream' => 'rim', 'piece' => 'buah', 'cartridge' => 'kartrid', 'bottle' => 'botol'];
        foreach ($assetUnits as $oldUnit => $newUnit) {
            DB::table('assets')->where('unit', $oldUnit)->update(['unit' => $newUnit]);
        }

        $locations = [
            'Room 101' => 'Ruang 101',
            'Room 102' => 'Ruang 102',
            'Science Lab' => 'Lab Sains',
            'Computer Lab' => 'Lab Komputer',
            'Library' => 'Perpustakaan',
            'Main Hall' => 'Aula Utama',
            'Admin Office' => 'Kantor Tata Usaha',
            'Warehouse' => 'Gudang',
            'Cafeteria' => 'Kafetaria',
            'Sports Hall' => 'Aula Olahraga',
        ];

        foreach ($locations as $old => $new) {
            DB::table('assets')->where('location', $old)->update(['location' => $new]);
        }

        // Kategori buku (kode tidak diubah).
        $bookCategories = [
            'FIC' => ['Fiksi', 'Novel, cerpen, dan sastra.'],
            'SCI' => ['Sains', 'Fisika, biologi, kimia, dan sains umum.'],
            'HIS' => ['Sejarah & Sosial', 'Sejarah, geografi, dan ilmu sosial.'],
            'REF' => ['Referensi', 'Kamus, ensiklopedia, dan atlas.'],
            'LNG' => ['Bahasa', 'Pembelajaran bahasa Indonesia, Inggris, dan asing.'],
            'CHL' => ['Anak', 'Buku bergambar dan bacaan awal.'],
            'TEC' => ['Teknologi', 'Komputasi, rekayasa, dan pemrograman.'],
            'REL' => ['Agama & Etika', 'Studi agama dan pendidikan karakter.'],
        ];

        foreach ($bookCategories as $code => [$name, $description]) {
            DB::table('book_categories')->where('code', $code)->update([
                'name' => $name,
                'description' => $description,
            ]);
        }

        // Obat klinik: nama dan satuan tampilan (kategori/enum tidak diubah).
        $medicines = [
            'Oral Rehydration Salt' => ['Oralit', 'sachet'],
            'Antiseptic Solution 100ml' => ['Larutan Antiseptik 100ml', 'botol'],
            'Rolled Bandage 10cm' => ['Perban Gulung 10cm', 'gulung'],
            'Sterile Gauze Pack' => ['Kasa Steril', 'pak'],
            'Cough Syrup 60ml' => ['Sirup Batuk 60ml', 'botol'],
            'Saline Eye Drops' => ['Tetes Mata Salin', 'botol'],
            'Povidone Iodine 60ml' => ['Povidone Iodine 60ml', 'botol'],
            'Activated Charcoal' => ['Arang Aktif', 'tablet'],
            'Amoxicillin 500mg' => ['Amoxicillin 500mg', 'kapsul'],
        ];

        foreach ($medicines as $oldName => [$newName, $unit]) {
            DB::table('medicines')->where('name', $oldName)->update([
                'name' => $newName,
                'unit' => $unit,
            ]);
        }

        // Kunjungan klinik hasil seed.
        $visitText = [
            'complaint' => [
                'Headache' => 'Sakit kepala',
                'Stomach ache' => 'Mual dan sakit perut',
                'Fever 38.2°C' => 'Demam 38.2°C',
                'Allergic rash' => 'Ruam alergi',
                'Sprained ankle' => 'Pergelangan kaki terkilir',
                'Nose bleeding' => 'Mimisan',
                'Cough and cold' => 'Batuk dan pilek',
                'Minor cut on hand' => 'Luka kecil di tangan',
                'Dizziness' => 'Pusing',
                'Asthma tightness' => 'Sesak asma',
            ],
            'diagnosis' => [
                'Tension headache' => 'Sakit kepala tegang',
                'Mild gastritis' => 'Gastritis ringan',
                'Viral fever' => 'Demam karena virus',
                'Skin allergy' => 'Alergi kulit',
                'Grade 1 ankle sprain' => 'Keseleo pergelangan kaki derajat 1',
                'Epistaxis' => 'Epistaksis',
                'Upper respiratory infection' => 'Infeksi saluran pernapasan atas',
                'Superficial laceration' => 'Laserasi superfisial',
                'Mild dehydration' => 'Dehidrasi ringan',
                'Mild asthma exacerbation' => 'Serangan asma ringan',
            ],
            'treatment' => [
                'Rest and hydration advised' => 'Istirahat dan cukup cairan',
                'Light meal recommended' => 'Makan makanan ringan',
                'Sent home for rest' => 'Dipulangkan untuk istirahat',
                'Avoid allergen, monitor rash' => 'Hindari alergen, pantau ruam',
                'RICE protocol applied' => 'Diterapkan protokol RICE',
                'Pressure applied, checked 15 minutes' => 'Ditekan, dicek 15 menit',
                'Warm fluids, monitor' => 'Minum hangat, pantau',
                'Wound cleaned and dressed' => 'Luka dibersihkan dan dibalut',
                'Rest, hydration, canteen breakfast' => 'Istirahat, minum, sarapan kantin',
                'Inhaler administered, parents notified' => 'Inhaler diberikan, orang tua dihubungi',
            ],
        ];

        foreach ($visitText as $column => $map) {
            foreach ($map as $old => $new) {
                DB::table('clinic_visits')->where($column, $old)->update([$column => $new]);
            }
        }

        // Rekam medis hasil seed.
        $allergies = [
            'Peanuts' => 'Kacang tanah',
            'Dust and pollen' => 'Debu dan serbuk sari',
            'Penicillin' => 'Penisilin',
            'Egg white' => 'Putih telur',
            'Dust' => 'Debu',
            'Shellfish' => 'Kerang',
        ];

        foreach ($allergies as $old => $new) {
            DB::table('medical_records')->where('allergies', $old)->update(['allergies' => $new]);
        }

        $conditions = [
            'Mild asthma' => 'Asma ringan',
            'Allergic rhinitis' => 'Rinitis alergi',
            'Eczema' => 'Eksim',
            'Hypertension' => 'Hipertensi',
        ];

        foreach ($conditions as $old => $new) {
            DB::table('medical_records')->where('chronic_conditions', $old)->update(['chronic_conditions' => $new]);
        }

        // Aturan pakai obat yang sudah diberikan.
        DB::table('medicine_dispenses')
            ->where('dosage_instructions', 'like', 'Take % after meals, 3 times daily.')
            ->orderBy('id')
            ->get(['id', 'dosage_instructions'])
            ->each(function ($row) {
                $instructions = preg_replace(
                    '/^Take (.+) after meals, 3 times daily\.$/',
                    'Minum $1 setelah makan, 3 kali sehari.',
                    $row->dosage_instructions
                );

                DB::table('medicine_dispenses')->where('id', $row->id)->update(['dosage_instructions' => $instructions]);
            });

        // Kafetaria: deskripsi menu, judul, alergen, dan catatan mutasi.
        DB::table('cafeteria_menus')
            ->where('title', 'Pancake & Fruit Bowl')
            ->update(['title' => 'Pancake & Mangkuk Buah']);

        DB::table('cafeteria_menus')
            ->where('description', 'Balanced lunch set prepared by the central kitchen.')
            ->update(['description' => 'Paket makan siang gizi seimbang dari dapur pusat.']);

        $allergens = [
            'Egg' => 'Telur',
            'Soy' => 'Kedelai',
            'Peanuts' => 'Kacang',
            'Milk' => 'Susu',
            'Gluten, Milk' => 'Gluten, Susu',
        ];

        foreach ($allergens as $old => $new) {
            DB::table('menu_items')->where('allergens', $old)->update(['allergens' => $new]);
        }

        DB::table('cafeteria_stock_movements')
            ->where('note', 'Opening balance')
            ->update(['note' => 'Saldo awal']);

        // Pegawai dan akun hasil seed.
        $employees = [
            'position' => [
                'Mathematics Teacher' => 'Guru Matematika',
                'Indonesian Language Teacher' => 'Guru Bahasa Indonesia',
                'Science Teacher' => 'Guru IPA',
                'English Teacher' => 'Guru Bahasa Inggris',
                'Administrative Officer' => 'Staf Administrasi',
                'Finance Staff' => 'Staf Keuangan',
                'IT Support' => 'Dukungan TI',
                'School Bus Driver' => 'Sopir Bus Sekolah',
                'Security Officer' => 'Petugas Keamanan',
                'Cleaning Staff' => 'Petugas Kebersihan',
            ],
            'department' => [
                'Academic' => 'Akademik',
                'Administration' => 'Administrasi',
                'Finance' => 'Keuangan',
                'Technology' => 'Teknologi',
                'Operations' => 'Operasional',
            ],
            'major' => [
                'Mathematics Education' => 'Pendidikan Matematika',
                'Indonesian Literature' => 'Sastra Indonesia',
                'English Education' => 'Pendidikan Bahasa Inggris',
                'Office Administration' => 'Administrasi Perkantoran',
                'Accounting' => 'Akuntansi',
                'Information Systems' => 'Sistem Informasi',
            ],
            'religion' => [
                'Christian' => 'Kristen',
                'Catholic' => 'Katolik',
                'Buddhist' => 'Buddha',
            ],
        ];

        foreach ($employees as $column => $map) {
            foreach ($map as $old => $new) {
                DB::table('employees')->where($column, $old)->update([$column => $new]);
            }
        }

        $jobs = [
            'System Administrator' => 'Administrator Sistem',
            'Principal' => 'Kepala Sekolah',
            'HR Manager' => 'Manajer SDM',
            'Asset Manager' => 'Manajer Aset',
            'Head Librarian' => 'Kepala Pustakawan',
            'School Nurse' => 'Perawat Sekolah',
            'Transport Coordinator' => 'Koordinator Transportasi',
            'Cafeteria Manager' => 'Manajer Kafetaria',
            'Mathematics Teacher' => 'Guru Matematika',
        ];

        foreach ($jobs as $old => $new) {
            DB::table('users')->where('job_title', $old)->update(['job_title' => $new]);
        }

        // Data siswa hasil seed.
        foreach (['Christian' => 'Kristen', 'Catholic' => 'Katolik', 'Buddhist' => 'Buddha'] as $old => $new) {
            DB::table('students')->where('religion', $old)->update(['religion' => $new]);
        }

        $occupations = [
            'Entrepreneur' => 'Wirausaha',
            'Civil Servant' => 'Pegawai Negeri',
            'Teacher' => 'Guru',
            'Engineer' => 'Insinyur',
            'Doctor' => 'Dokter',
            'Private Employee' => 'Karyawan Swasta',
            'Trader' => 'Pedagang',
        ];

        foreach ($occupations as $old => $new) {
            DB::table('students')->where('guardian_occupation', $old)->update(['guardian_occupation' => $new]);
        }

        // Nama cabang (kode tidak diubah).
        $branches = [
            'NGS-MAIN' => 'Kampus Utama',
            'NGS-SOUTH' => 'Kampus Selatan',
            'NGS-ELEM' => 'Sayap SD',
            'BCA-DAGO' => 'Kampus Dago',
            'BCA-NORTH' => 'Kampus Utara',
            'HBS-DARMO' => 'Kampus Darmo',
            'HBS-EAST' => 'Kampus Timur',
        ];

        foreach ($branches as $code => $name) {
            DB::table('branches')->where('code', $code)->update(['name' => $name]);
        }

        // Catatan kunjungan PPDB hasil seed.
        if (Schema::hasColumn('ppdb_visits', 'notes')) {
            $notes = [
                'Presented the PPDB programme and met the school counsellor.' => 'Memaparkan program PPDB dan bertemu guru BK.',
                'Check-in recorded while still on the road, needs admin review.' => 'Check-in dicatat saat masih di perjalanan, perlu ditinjau admin.',
            ];

            foreach ($notes as $old => $new) {
                DB::table('ppdb_visits')->where('notes', $old)->update(['notes' => $new]);
            }
        }
    }

    public function down(): void
    {
        // Label lama tidak dikembalikan karena hanya bersifat tampilan.
    }
};
