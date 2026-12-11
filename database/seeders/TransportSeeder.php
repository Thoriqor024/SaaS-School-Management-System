<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\TransportVehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class TransportSeeder extends Seeder
{
    public function run(): void
    {
        $faker = \Faker\Factory::create('id_ID');
        $branches = Branch::with('school')->get();

        $plates = ['B 7123 NGS', 'B 8841 NGS', 'B 9012 NGS', 'D 1188 BCA', 'D 2201 BCA', 'L 8801 HBS', 'L 8932 HBS'];

        $vehicleIndex = 0;
        $schools = $branches->groupBy('school_id');

        foreach ($schools as $schoolId => $schoolBranches) {
            $branch = $schoolBranches->first();

            $vehicle = TransportVehicle::updateOrCreate(
                ['plate_number' => $plates[$vehicleIndex % count($plates)]],
                [
                    'school_id' => $schoolId,
                    'branch_id' => $branch->id,
                    'brand' => 'Hino',
                    'model' => 'RK8 Coach',
                    'type' => 'bus',
                    'capacity' => 45,
                    'year' => 2021,
                    'condition' => 'good',
                    'status' => 'active',
                    'driver_employee_id' => Employee::where('school_id', $schoolId)->where('type', 'general')->value('id'),
                    'attendant_name' => $faker->name('female'),
                    'tax_expiry' => Carbon::today()->addMonths(7)->toDateString(),
                    'insurance_expiry' => Carbon::today()->addMonths(4)->toDateString(),
                ]
            );
            $vehicleIndex++;

            TransportVehicle::updateOrCreate(
                ['plate_number' => $plates[$vehicleIndex % count($plates)]],
                [
                    'school_id' => $schoolId,
                    'branch_id' => $schoolBranches->last()->id,
                    'brand' => 'Toyota',
                    'model' => 'HiAce',
                    'type' => 'van',
                    'capacity' => 15,
                    'year' => 2022,
                    'condition' => 'good',
                    'status' => 'active',
                    'driver_employee_id' => Employee::where('school_id', $schoolId)->where('type', 'general')->skip(1)->value('id'),
                    'attendant_name' => $faker->name('female'),
                    'tax_expiry' => Carbon::today()->addMonths(3)->toDateString(),
                    'insurance_expiry' => Carbon::today()->addMonths(9)->toDateString(),
                ]
            );
            $vehicleIndex++;
        }
    }
}