<?php

namespace Tests\Feature;

use App\Models\LibraryMember;
use App\Models\LibraryVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryVisitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_check_in_creates_a_visit_for_a_valid_member_code(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $member = LibraryMember::query()->where('status', 'active')->firstOrFail();

        $this->post('/library/visits', [
            'member_code' => $member->member_code,
            'purpose' => 'Baca di tempat',
            'notes' => 'Kunjungan uji',
        ])->assertRedirect();

        $this->assertDatabaseHas('library_visits', [
            'library_member_id' => $member->id,
            'purpose' => 'Baca di tempat',
        ]);
    }

    public function test_check_in_is_rejected_for_an_unknown_member_code(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->post('/library/visits', [
            'member_code' => 'LIB-DOESNOTEXIST',
            'purpose' => 'Baca di tempat',
        ])->assertSessionHasErrors('member_code');

        $this->assertSame(0, LibraryVisit::query()->count());
    }

    public function test_check_in_is_rejected_for_an_inactive_member(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $member = LibraryMember::query()->firstOrFail();
        $member->update(['status' => 'inactive']);

        $this->post('/library/visits', [
            'member_code' => $member->member_code,
            'purpose' => 'Baca di tempat',
        ])->assertSessionHas('error');

        $this->assertSame(0, LibraryVisit::query()->where('library_member_id', $member->id)->count());
    }

    public function test_visit_page_renders_for_a_user_with_library_view(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/library/visits')->assertOk();
        $page = $this->get('/library/visits')->viewData('page');
        $this->assertSame('Library/Visits', $page['component']);
    }

    public function test_visit_deletion_requires_library_manage(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $member = LibraryMember::query()->where('status', 'active')->firstOrFail();
        $this->post('/library/visits', [
            'member_code' => $member->member_code,
            'purpose' => 'Baca di tempat',
        ])->assertRedirect();

        $visit = LibraryVisit::query()->firstOrFail();

        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $this->actingAs($teacher)->delete('/library/visits/'.$visit->id)->assertForbidden();

        $this->actingAs($admin)->delete('/library/visits/'.$visit->id)->assertRedirect();
        $this->assertDatabaseMissing('library_visits', ['id' => $visit->id]);
    }

    public function test_visits_can_be_exported_as_csv_and_pdf(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $member = LibraryMember::query()->where('status', 'active')->firstOrFail();
        $this->post('/library/visits', [
            'member_code' => $member->member_code,
            'purpose' => 'Baca di tempat',
        ])->assertRedirect();

        $today = now()->toDateString();
        $csv = $this->get('/library/visits/export?format=csv&from='.$today.'&to='.$today)->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));
        $this->assertStringContainsString('Kunjungan perpustakaan', $csv->streamedContent());

        $pdf = $this->get('/library/visits/export?format=pdf&from='.$today.'&to='.$today)->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_export_requires_library_manage_permission(): void
    {
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $this->actingAs($teacher);

        $this->get('/library/visits/export?format=csv')->assertForbidden();
    }
}
