<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class AssetSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'IT & Komputer', 'code' => 'IT', 'kind' => 'fixed', 'description' => 'Laptop, desktop, proyektor, dan perangkat jaringan.'],
            ['name' => 'Perabot Kelas', 'code' => 'FURN', 'kind' => 'fixed', 'description' => 'Meja, kursi, papan tulis, dan lemari siswa.'],
            ['name' => 'Peralatan Laboratorium', 'code' => 'LAB', 'kind' => 'fixed', 'description' => 'Instrumen lab sains dan perlengkapan keselamatan.'],
            ['name' => 'Peralatan Olahraga', 'code' => 'SPT', 'kind' => 'fixed', 'description' => 'Bola, net, matras, dan perlengkapan atletik.'],
            ['name' => 'Perlengkapan Kantor', 'code' => 'SUP', 'kind' => 'consumable', 'description' => 'Kertas, alat tulis, dan habis pakai printer.'],
            ['name' => 'Perlengkapan Kebersihan', 'code' => 'CLN', 'kind' => 'consumable', 'description' => 'Deterjen, disinfektan, dan alat kebersihan.'],
            ['name' => 'Aset Perpustakaan', 'code' => 'LIB', 'kind' => 'fixed', 'description' => 'Rak, meja baca, dan terminal katalog.'],
            ['name' => 'Dapur & Kafetaria', 'code' => 'CAF', 'kind' => 'fixed', 'description' => 'Peralatan masak, nampan, dan alat saji.'],
        ];

        $categoryModels = [];
        foreach ($categories as $category) {
            $categoryModels[$category['code']] = AssetCategory::updateOrCreate(['code' => $category['code']], $category);
        }

        $templates = [
            ['IT', 'Laptop Siswa', 'fixed', 12, 'unit'],
            ['IT', 'Proyektor Kelas', 'fixed', 3, 'unit'],
            ['IT', 'Switch Jaringan 24-port', 'fixed', 1, 'unit'],
            ['IT', 'Komputer Desktop (Lab)', 'fixed', 10, 'unit'],
            ['FURN', 'Meja Siswa', 'fixed', 40, 'unit'],
            ['FURN', 'Kursi Siswa', 'fixed', 40, 'unit'],
            ['FURN', 'Meja Guru', 'fixed', 2, 'unit'],
            ['FURN', 'Papan Tulis 120x240', 'fixed', 2, 'unit'],
            ['LAB', 'Mikroskop', 'fixed', 6, 'unit'],
            ['LAB', 'Pembakar Bunsen', 'fixed', 8, 'unit'],
            ['LAB', 'Kacamata Pelindung', 'fixed', 30, 'unit'],
            ['SPT', 'Bola Basket', 'fixed', 8, 'unit'],
            ['SPT', 'Net Bola Voli', 'fixed', 2, 'unit'],
            ['SPT', 'Matras Atletik', 'fixed', 4, 'unit'],
            ['SUP', 'Rim Kertas A4', 'consumable', 120, 'rim'],
            ['SUP', 'Spidol Papan Tulis', 'consumable', 90, 'buah'],
            ['SUP', 'Toner Printer', 'consumable', 12, 'kartrid'],
            ['CLN', 'Pembersih Lantai 5L', 'consumable', 24, 'botol'],
            ['CLN', 'Hand Sanitizer 1L', 'consumable', 30, 'botol'],
            ['LIB', 'Meja Baca Perpustakaan', 'fixed', 6, 'unit'],
            ['LIB', 'Rak Buku', 'fixed', 12, 'unit'],
            ['CAF', 'Panci Masak Stainless', 'fixed', 6, 'unit'],
            ['CAF', 'Nampan Makan', 'fixed', 150, 'unit'],
            ['CAF', 'Rak Piring', 'fixed', 8, 'unit'],
        ];

        $locations = ['Ruang 101', 'Ruang 102', 'Lab Sains', 'Lab Komputer', 'Perpustakaan', 'Aula Utama', 'Kantor Tata Usaha', 'Gudang', 'Kafetaria', 'Aula Olahraga'];
        $conditions = ['good', 'good', 'good', 'good', 'good', 'good', 'minor_damage', 'minor_damage', 'major_damage', 'broken'];
        $statuses = ['in_use', 'in_use', 'in_use', 'in_use', 'in_storage', 'maintenance', 'retired'];

        $sequence = 1;
        $branches = Branch::with('school')->get();

        foreach ($branches as $branch) {
            $employeeId = Employee::where('branch_id', $branch->id)->value('id');
            $selection = $templates;
            shuffle($selection);
            $selection = array_slice($selection, 0, random_int(14, 20));

            foreach ($selection as $template) {
                [$categoryCode, $name, $type, $quantity, $unit] = $template;
                $condition = $conditions[array_rand($conditions)];
                $status = $statuses[array_rand($statuses)];

                if ($condition === 'broken' && $status === 'in_use') {
                    $status = 'maintenance';
                }

                Asset::updateOrCreate(
                    ['asset_code' => 'AST-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT)],
                    [
                        'school_id' => $branch->school_id,
                        'branch_id' => $branch->id,
                        'asset_category_id' => $categoryModels[$categoryCode]->id,
                        'name' => $name,
                        'type' => $type,
                        'quantity' => $quantity + random_int(0, 5),
                        'unit' => $unit,
                        'condition' => $condition,
                        'status' => $status,
                        'location' => $locations[array_rand($locations)],
                        'assigned_to_employee_id' => $type === 'fixed' && random_int(0, 1) ? $employeeId : null,
                        'purchase_date' => now()->subMonths(random_int(2, 70))->toDateString(),
                        'purchase_price' => random_int(15, 1800) * 100000,
                        'warranty_until' => now()->addMonths(random_int(-12, 30))->toDateString(),
                        'last_checked_at' => now()->subDays(random_int(1, 200))->toDateString(),
                        'notes' => null,
                    ]
                );

                $sequence++;
            }
        }
    }
}
