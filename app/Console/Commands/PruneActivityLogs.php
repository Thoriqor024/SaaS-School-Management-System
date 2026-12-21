<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity:prune {--days=90 : Hapus log yang lebih lama dari jumlah hari ini}';

    protected $description = 'Delete old activity log rows to keep the audit table bounded.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = ActivityLog::query()->where('created_at', '<', $cutoff)->delete();

        $this->info($deleted.' log aktivitas lebih dari '.$days.' hari dihapus.');

        return self::SUCCESS;
    }
}
