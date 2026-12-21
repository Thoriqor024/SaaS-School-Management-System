<?php

namespace App\Console\Commands;

use App\Support\BackupService;
use Illuminate\Console\Command;

class CreateBackup extends Command
{
    protected $signature = 'backup:create {--keep=7 : Jumlah backup terbaru yang disimpan}';

    protected $description = 'Create a zip backup of the database and uploaded files, then prune older backups.';

    public function handle(BackupService $backups): int
    {
        $backup = $backups->create();
        $this->info('Backup dibuat: '.$backup['name'].' ('.$backup['photos'].' foto, '.$backup['tables'].' tabel)');

        $keep = max(1, (int) $this->option('keep'));
        $old = array_slice($backups->backups(), $keep);
        foreach ($old as $item) {
            $backups->delete($item['name']);
        }

        if ($old !== []) {
            $this->info(count($old).' backup lama dihapus.');
        }

        return self::SUCCESS;
    }
}
