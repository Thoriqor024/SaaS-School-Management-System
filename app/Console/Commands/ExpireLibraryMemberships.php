<?php

namespace App\Console\Commands;

use App\Models\LibraryMember;
use Illuminate\Console\Command;

class ExpireLibraryMemberships extends Command
{
    protected $signature = 'library:expire-memberships';

    protected $description = 'Mark active library memberships whose expiry date has passed as expired.';

    public function handle(): int
    {
        // Only active memberships move to expired, so running this repeatedly is
        // a no-op once the status is already correct.
        $affected = LibraryMember::query()
            ->where('status', 'active')
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', today())
            ->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);

        $this->info($affected.' membership(s) expired.');

        return self::SUCCESS;
    }
}
