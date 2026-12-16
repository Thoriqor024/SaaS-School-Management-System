<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        // Only accounts that take part in attendance, and only past days, so a
        // demo install still starts with an empty "today" record.
        $users = User::with(['roles', 'employee'])
            ->whereNotNull('school_id')
            ->get()
            ->filter(fn (User $user) => ! $user->isExcludedFromAttendance());

        $statuses = ['present', 'present', 'present', 'present', 'late', 'remote', 'sick', 'leave'];

        for ($daysAgo = 14; $daysAgo >= 1; $daysAgo--) {
            $day = Carbon::today()->subDays($daysAgo);

            // A school week runs Monday to Friday.
            if ($day->isWeekend()) {
                continue;
            }

            foreach ($users as $user) {
                $status = $statuses[array_rand($statuses)];

                if (in_array($status, ['sick', 'leave'], true)) {
                    Attendance::updateOrCreate(
                        ['user_id' => $user->id, 'work_date' => $day->toDateString()],
                        [
                            'employee_id' => $user->employee_id,
                            'school_id' => $user->school_id,
                            'branch_id' => $user->branch_id,
                            'status' => $status,
                            'check_in_at' => null,
                            'check_out_at' => null,
                            'late_minutes' => 0,
                            'source' => 'self',
                            'notes' => $status === 'sick' ? 'Demam, istirahat di rumah.' : 'Keperluan keluarga.',
                        ]
                    );

                    continue;
                }

                $checkIn = $status === 'late'
                    ? $day->copy()->setTime(8, random_int(5, 40))
                    : $day->copy()->setTime(7, random_int(35, 59));

                $lateMinutes = max(0, (int) $day->copy()->setTime(8, 0)->diffInMinutes($checkIn, false));

                Attendance::updateOrCreate(
                    ['user_id' => $user->id, 'work_date' => $day->toDateString()],
                    [
                        'employee_id' => $user->employee_id,
                        'school_id' => $user->school_id,
                        'branch_id' => $user->branch_id,
                        'status' => $status,
                        'check_in_at' => $checkIn,
                        'check_out_at' => $day->copy()->setTime(16, random_int(0, 25)),
                        'late_minutes' => $lateMinutes,
                        'source' => 'self',
                        'notes' => null,
                    ]
                );
            }
        }
    }
}
