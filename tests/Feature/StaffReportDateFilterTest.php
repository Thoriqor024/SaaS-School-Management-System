<?php

namespace Tests\Feature;

use App\Models\StaffReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffReportDateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@siswahub.test')->firstOrFail());
    }

    public function test_date_filter_limits_reports_and_counts(): void
    {
        $reporter = User::where('email', 'teacher@siswahub.test')->firstOrFail();

        $old = StaffReport::create([
            'reporter_id' => $reporter->id,
            'school_id' => $reporter->school_id,
            'addressee' => 'TU',
            'content' => 'Laporan lama',
            'urgency' => 'biasa',
            'status' => 'baru',
        ]);
        $old->created_at = now()->subDays(10);
        $old->save();

        $recent = StaffReport::create([
            'reporter_id' => $reporter->id,
            'school_id' => $reporter->school_id,
            'addressee' => 'TU',
            'content' => 'Laporan baru',
            'urgency' => 'biasa',
            'status' => 'baru',
        ]);

        $all = $this->get('/laporan/kelola')->assertOk();
        $allProps = $all->viewData('page')['props'];
        $this->assertSame(2, $allProps['counts']['total']);
        $this->assertCount(2, $allProps['reports']['data']);

        $from = now()->subDay()->toDateString();
        $to = now()->toDateString();
        $filtered = $this->get('/laporan/kelola?from='.$from.'&to='.$to)->assertOk();
        $filteredProps = $filtered->viewData('page')['props'];
        $this->assertSame(1, $filteredProps['counts']['total']);
        $this->assertCount(1, $filteredProps['reports']['data']);
        $this->assertSame($recent->id, $filteredProps['reports']['data'][0]['id']);
    }
}