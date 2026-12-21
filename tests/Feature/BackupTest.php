<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Support\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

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

    private function makeArchive(string $label, array $database, bool $withManifest = true, bool $withDatabase = true): string
    {
        $path = tempnam(sys_get_temp_dir(), 'siswahub-test-');

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($withManifest) {
            $zip->addFromString('manifest.json', json_encode([
                'app' => 'SiswaHub',
                'created_at' => now()->toIso8601String(),
                'driver' => 'sqlite',
                'tables' => array_map(fn ($rows) => count($rows), $database),
            ]));
        }
        if ($withDatabase) {
            $zip->addFromString('database.json', json_encode($database));
        }
        $zip->close();

        return $path;
    }

    private function upload(string $path, string $name = 'backup.zip'): UploadedFile
    {
        return new UploadedFile($path, $name, 'application/zip', null, true);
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
        $response = $this->post('/settings/backup/restore', ['backup' => $this->upload($path, $name)]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStringContainsString('Backup pengaman', (string) $response->getSession()->get('success'));

        $this->assertSame($originalName, $school->fresh()->name);
        $this->assertSame('isi-foto-asli', Storage::disk('public')->get('photos/students/contoh.txt'));

        // A safety backup of the pre-restore state is stored automatically.
        $backups = (new BackupService())->backups();
        $this->assertCount(2, $backups);
        $safety = array_values(array_filter($backups, fn ($backup) => $backup['name'] !== $name));
        $this->assertCount(1, $safety);
        $this->assertArrayHasKey('tables', (new BackupService())->inspect((new BackupService())->find($safety[0]['name'])));
    }

    public function test_backup_retention_keeps_only_the_newest_archives(): void
    {
        $this->artisan('backup:create --keep=2')->assertSuccessful();
        $first = (new BackupService())->backups()[0]['name'];

        $this->travel(1)->minutes();
        $this->artisan('backup:create --keep=2')->assertSuccessful();

        $this->travel(1)->minutes();
        $this->artisan('backup:create --keep=2')->assertSuccessful();

        $names = array_column((new BackupService())->backups(), 'name');
        $this->assertCount(2, $names);
        $this->assertNotContains($first, $names);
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

    public function test_restore_rejects_an_invalid_archive_without_changing_data_or_making_a_backup(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $school = School::orderBy('code')->firstOrFail();
        $originalName = $school->name;

        $missingDatabase = $this->makeArchive('missing-db', [], true, false);

        try {
            $response = $this->post('/settings/backup/restore', ['backup' => $this->upload($missingDatabase, 'rusak.zip')]);
        } finally {
            @unlink($missingDatabase);
        }

        $response->assertRedirect();
        $this->assertStringContainsString('Pemulihan gagal', (string) $response->getSession()->get('error'));
        $this->assertSame($originalName, $school->fresh()->name);
        $this->assertCount(0, (new BackupService())->backups());
    }

    public function test_failed_restore_rolls_back_database_and_keeps_the_safety_backup(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->post('/settings/backup')->assertRedirect();
        $source = (new BackupService())->find((new BackupService())->backups()[0]['name']);

        $zip = new ZipArchive();
        $zip->open($source);
        $manifest = $zip->getFromName('manifest.json');
        $database = json_decode((string) $zip->getFromName('database.json'), true);
        $zip->close();

        // A school without a name violates the NOT NULL constraint during restore.
        $database['schools'][0]['name'] = null;
        $broken = $this->makeArchive('broken', $database);
        // Preserve the original manifest shape as well.
        $fix = new ZipArchive();
        $fix->open($broken);
        $fix->addFromString('manifest.json', (string) $manifest);
        $fix->close();

        $school = School::orderBy('code')->firstOrFail();
        $school->update(['name' => 'Diubah Sebelum Restore Gagal']);
        $schoolCount = School::count();

        try {
            $response = $this->post('/settings/backup/restore', ['backup' => $this->upload($broken, 'rusak.zip')]);
        } finally {
            @unlink($broken);
        }

        $response->assertRedirect();
        $this->assertStringContainsString('Pemulihan gagal', (string) $response->getSession()->get('error'));
        $this->assertSame('Diubah Sebelum Restore Gagal', $school->fresh()->name);
        $this->assertSame($schoolCount, School::count());
        $this->assertCount(2, (new BackupService())->backups());
    }

    public function test_restore_is_blocked_while_another_restore_is_running(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->post('/settings/backup')->assertRedirect();
        $name = (new BackupService())->backups()[0]['name'];
        $path = (new BackupService())->find($name);

        $school = School::orderBy('code')->firstOrFail();
        $originalName = $school->name;
        $school->update(['name' => 'Diubah Saat Restore Dikunci']);

        $lock = Cache::lock('backup:restore', 300);
        $this->assertTrue($lock->get());

        try {
            $response = $this->post('/settings/backup/restore', ['backup' => $this->upload($path, $name)]);
        } finally {
            $lock->release();
        }

        $response->assertRedirect();
        $this->assertStringContainsString('sedang berjalan', (string) $response->getSession()->get('error'));
        $this->assertSame('Diubah Saat Restore Dikunci', $school->fresh()->name);
    }

    public function test_restore_route_is_rate_limited(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->post('/settings/backup/restore', [])->assertRedirect();
        }

        $this->post('/settings/backup/restore', [])->assertStatus(429);
    }

    public function test_postgresql_restore_uses_ordering_and_encodes_booleans(): void
    {
        $service = new BackupService();

        // PostgreSQL restores rely on parent-first ordering, not session pragmas.
        $this->assertFalse($service->togglesForeignKeys('pgsql'));
        $this->assertTrue($service->togglesForeignKeys('sqlite'));

        $rows = $service->prepareRows(
            [['is_active' => true, 'extra' => 'x'], ['is_active' => false]],
            ['is_active'],
            'pgsql'
        );

        $this->assertSame([['is_active' => 't'], ['is_active' => 'f']], $rows);
        $this->assertSame([['is_active' => 1]], $service->prepareRows([['is_active' => true]], ['is_active'], 'sqlite'));

        $archive = $this->makeArchive('pg', ['contoh' => []]);
        try {
            $inspected = $service->inspect($archive);
        } finally {
            @unlink($archive);
        }

        $this->assertSame('sqlite', $inspected['driver']);
        $this->assertSame(0, $inspected['tables']);
    }

    public function test_non_super_admins_cannot_open_or_use_backup_routes(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();

        $this->actingAs($principal);

        $this->get('/settings/backup')->assertForbidden();
        $this->post('/settings/backup')->assertForbidden();
        $this->get('/settings/backup/siswahub-backup-20260101-000000.zip/download')->assertForbidden();
        $this->delete('/settings/backup/siswahub-backup-20260101-000000.zip')->assertForbidden();
        $this->post('/settings/backup/restore', [])->assertForbidden();
        $this->assertCount(0, (new BackupService())->backups());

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
