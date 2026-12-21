<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Support\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_super_admin_can_create_list_and_download_backup(): void
    {
        Storage::disk('public')->put('photos/students/contoh.txt', 'isi-foto');

        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->post('/settings/backup')->assertRedirect();

        $backups = (new BackupService())->backups();
        $this->assertCount(1, $backups);
        $name = $backups[0]['name'];
        $this->assertStringStartsWith('siswahub-backup-', $name);
        $this->assertGreaterThan(0, $backups[0]['size']);

        $page = $this->get('/settings/backup')->assertOk();
        $this->assertSame('Settings/Backup', $page->viewData('page')['component']);
        $props = $page->viewData('page')['props'];
        $this->assertCount(1, $props['backups']);
        $this->assertTrue($props['canRestore']);

        $this->get('/settings/backup/'.$name.'/download')->assertOk();
    }

    public function test_backup_and_restore_recovers_database_rows_and_photos(): void
    {
        Storage::disk('public')->put('photos/students/contoh.txt', 'isi-foto-asli');

        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->post('/settings/backup')->assertRedirect();
        $name = (new BackupService())->backups()[0]['name'];

        $school = School::orderBy('code')->firstOrFail();
        $originalName = $school->name;

        // Change data after the backup was made.
        $school->update(['name' => 'Diubah Setelah Backup']);
        Storage::disk('public')->delete('photos/students/contoh.txt');
        Storage::disk('public')->put('photos/students/baru.txt', 'tidak-ada-di-backup');

        $path = (new BackupService())->find($name);
        $upload = new UploadedFile($path, $name, 'application/zip', null, true);

        $this->post('/settings/backup/restore', ['backup' => $upload])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame($originalName, $school->fresh()->name);
        $this->assertSame('isi-foto-asli', Storage::disk('public')->get('photos/students/contoh.txt'));
    }

    public function test_backup_command_prunes_old_archives(): void
    {
        $this->artisan('backup:create --keep=1')->assertSuccessful();
        $first = (new BackupService())->backups()[0]['name'];

        $this->travel(2)->minutes();
        $this->artisan('backup:create --keep=1')->assertSuccessful();

        $backups = (new BackupService())->backups();
        $this->assertCount(1, $backups);
        $this->assertNotSame($first, $backups[0]['name']);
    }

    public function test_school_admin_cannot_restore_backup_and_teacher_cannot_open_backup_page(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();

        $this->actingAs($principal);

        $this->get('/settings/backup')->assertOk();
        $props = $this->get('/settings/backup')->viewData('page')['props'];
        $this->assertFalse($props['canRestore']);

        $this->post('/settings/backup/restore', [])->assertForbidden();

        $this->actingAs($teacher)->get('/settings/backup')->assertForbidden();
    }

    public function test_download_rejects_unknown_backup_names(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/settings/backup/tidak-ada.zip/download')->assertNotFound();
        $this->get('/settings/backup/..%2F..%2F.env/download')->assertNotFound();
    }
}
