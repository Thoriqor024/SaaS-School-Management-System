<?php

namespace Database\Seeders;

use App\Models\PpdbOriginImport;
use App\Models\PpdbTargetSchool;
use App\Models\PpdbVisit;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PpdbSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('slug', 'ppdb_officer')->first();

        if (! $role) {
            return;
        }

        $templates = [
            ['name' => 'SMP Negeri 1', 'level' => 'smp', 'status' => 'negeri', 'district' => 'Kota', 'estimate' => 280],
            ['name' => 'SMP Negeri 5', 'level' => 'smp', 'status' => 'negeri', 'district' => 'Kota', 'estimate' => 240],
            ['name' => 'MTs Negeri 2', 'level' => 'mts', 'status' => 'negeri', 'district' => 'Kecamatan Utara', 'estimate' => 210],
            ['name' => 'SMP Islam Al Hikmah', 'level' => 'smp', 'status' => 'swasta', 'district' => 'Kecamatan Timur', 'estimate' => 160],
            ['name' => 'SMP Negeri 12', 'level' => 'smp', 'status' => 'negeri', 'district' => 'Kecamatan Selatan', 'estimate' => 320],
            ['name' => 'MTs Al Falah', 'level' => 'mts', 'status' => 'swasta', 'district' => 'Kecamatan Barat', 'estimate' => 120],
        ];

        foreach (School::with('branches')->get() as $school) {
            $branch = $school->branches->first();
            $city = $school->city ?: 'Semarang';
            $code = strtolower(str_replace(' ', '', $school->code ?: 'school'));

            $officer = User::updateOrCreate(
                ['email' => "ppdb.{$code}@siswahub.test"],
                [
                    'name' => 'Petugas PPDB '.$school->name,
                    'password' => Hash::make('password'),
                    'school_id' => $school->id,
                    'branch_id' => $branch?->id,
                    'job_title' => 'Petugas PPDB',
                    'is_active' => true,
                ]
            );
            $officer->roles()->sync([$role->id]);

            $targets = collect();

            foreach ($templates as $index => $template) {
                $targets->push(PpdbTargetSchool::updateOrCreate(
                    ['school_id' => $school->id, 'name' => $template['name'].' '.$city],
                    [
                        'branch_id' => $branch?->id,
                        'npsn' => '20'.str_pad((string) ($index + 1), 6, '0', STR_PAD_LEFT),
                        'level' => $template['level'],
                        'status' => $template['status'],
                        'district' => $template['district'],
                        'city' => $city,
                        'address' => 'Jl. Pendidikan No. '.($index + 1).', '.$city,
                        'latitude' => -6.98 + ($index * 0.011),
                        'longitude' => 110.41 + ($index * 0.013),
                        'estimated_students' => $template['estimate'],
                        'pic_user_id' => $index < 3 ? $officer->id : null,
                        'aliases' => [$template['name'].' '.$city],
                        'notes' => null,
                    ]
                ));
            }

            // Two verified visits inside the radius and one officer who checked in from far away.
            foreach ([0, 1] as $index) {
                $target = $targets[$index];

                PpdbVisit::updateOrCreate(
                    ['target_school_id' => $target->id, 'user_id' => $officer->id, 'visit_date' => now()->subDays(6 - $index)->toDateString()],
                    [
                        'school_id' => $school->id,
                        'outcome' => 'visited',
                        'method' => $index === 0 ? 'presentation' : 'brochure',
                        'brochure_count' => $index === 0 ? 150 : 90,
                        'audience_count' => $index === 0 ? 120 : 60,
                        'checkin_latitude' => $target->latitude + 0.0006,
                        'checkin_longitude' => $target->longitude + 0.0005,
                        'accuracy_meters' => 12,
                        'distance_meters' => 82,
                        'is_verified' => true,
                        'notes' => 'Presented the PPDB programme and met the school counsellor.',
                        'verified_by' => $officer->id,
                        'verified_at' => now()->subDays(6 - $index),
                    ]
                );
            }

            $farTarget = $targets[4];
            PpdbVisit::updateOrCreate(
                ['target_school_id' => $farTarget->id, 'user_id' => $officer->id, 'visit_date' => now()->subDays(3)->toDateString()],
                [
                    'school_id' => $school->id,
                    'outcome' => 'visited',
                    'method' => 'brochure',
                    'brochure_count' => 40,
                    'audience_count' => 0,
                    'checkin_latitude' => $farTarget->latitude + 0.06,
                    'checkin_longitude' => $farTarget->longitude + 0.05,
                    'accuracy_meters' => 35,
                    'distance_meters' => 8400,
                    'is_verified' => false,
                    'notes' => 'Check-in recorded while still on the road, needs admin review.',
                ]
            );

            $import = PpdbOriginImport::updateOrCreate(
                ['school_id' => $school->id, 'period_label' => 'PPDB '.(now()->year).'/'.(now()->year + 1)],
                [
                    'original_name' => 'rekap-pendaftar-ppdb.pdf',
                    'file_path' => null,
                    'format' => 'pdf',
                    'total_rows' => 4,
                    'matched_rows' => 3,
                    'uploaded_by' => $officer->id,
                    'parsed_at' => now()->subDay(),
                ]
            );

            $import->rows()->delete();

            $sample = [
                [$targets[0], 'SMPN 1 '.$city, 18, 'fuzzy', 92.0],
                [$targets[1], 'SMP Negeri 5 '.$city, 9, 'exact', 100.0],
                [$targets[3], 'SMP Islam Al Hikmah '.$city, 4, 'fuzzy', 88.5],
                [null, 'SMP Muhammadiyah 3 '.$city, 3, 'none', null],
            ];

            foreach ($sample as [$target, $raw, $count, $type, $confidence]) {
                $import->rows()->create([
                    'raw_name' => $raw,
                    'normalized_name' => mb_strtolower($raw),
                    'target_school_id' => $target?->id,
                    'applicant_count' => $count,
                    'match_type' => $type,
                    'confidence' => $confidence,
                    'page' => 1,
                ]);
            }
        }
    }
}
