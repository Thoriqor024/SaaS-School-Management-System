<?php

namespace App\Http\Controllers;

use App\Support\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(Request $request, BackupService $backups): Response
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya super admin yang dapat mengelola backup.');

        return Inertia::render('Settings/Backup', [
            'backups' => $backups->backups(),
            'retention' => BackupService::RETENTION,
            'canRestore' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(Request $request, BackupService $backups): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya super admin yang dapat mengelola backup.');

        try {
            $backup = $backups->create();
        } catch (\Throwable $e) {
            return back()->with('error', 'Backup gagal dibuat: '.$e->getMessage());
        }

        return back()->with('success', 'Backup '.$backup['name'].' dibuat.');
    }

    public function download(Request $request, string $name, BackupService $backups): BinaryFileResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya super admin yang dapat mengelola backup.');

        $path = $backups->find($name);
        abort_if($path === null, 404);

        return response()->download($path, basename($path), ['Content-Type' => 'application/zip']);
    }

    public function destroy(Request $request, string $name, BackupService $backups): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya super admin yang dapat mengelola backup.');

        abort_unless($backups->delete($name), 404);

        return back()->with('success', 'Backup dihapus.');
    }

    public function restore(Request $request, BackupService $backups): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya super admin yang dapat memulihkan backup.');

        $request->validate([
            'backup' => ['required', 'file', 'mimes:zip', 'max:204800'],
        ], [
            'backup.required' => 'Pilih file backup (.zip) terlebih dahulu.',
            'backup.mimes' => 'File backup harus berupa arsip .zip.',
            'backup.max' => 'Ukuran file backup maksimal 200 MB.',
        ]);

        $lock = Cache::lock('backup:restore', 300);
        if (! $lock->get()) {
            return back()->with('error', 'Pemulihan lain sedang berjalan. Coba lagi beberapa saat.');
        }

        $file = $request->file('backup');
        $temporary = tempnam(sys_get_temp_dir(), 'siswahub-restore-');
        if ($temporary === false) {
            $lock->release();

            return back()->with('error', 'File sementara untuk pemulihan tidak dapat dibuat.');
        }

        try {
            $target = $temporary.'.zip';
            @unlink($temporary);
            if (! @copy($file->getRealPath(), $target)) {
                return back()->with('error', 'File backup gagal disalin.');
            }

            // Validate the archive before making the safety backup and touching data.
            $backups->inspect($target);

            $safety = $backups->create();
            $result = $backups->restore($target);
        } catch (\Throwable $e) {
            return back()->with('error', 'Pemulihan gagal: '.$e->getMessage());
        } finally {
            @unlink($temporary);
            @unlink($temporary.'.zip');
            $lock->release();
        }

        return back()->with(
            'success',
            'Data dipulihkan: '.$result['tables'].' tabel dan '.$result['photos'].' foto. Backup pengaman '.$safety['name'].' dibuat sebelum pemulihan.'
        );
    }
}
