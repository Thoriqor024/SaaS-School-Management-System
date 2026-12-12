<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The route and passenger features are gone, so only the vehicle table stays.
 * Each drop is guarded, so this migration is safe on databases that never had
 * the tables and on databases where an earlier cleanup already removed them.
 */
return new class extends Migration
{
    /**
     * Child tables go first so foreign keys never block a drop.
     */
    private array $tables = [
        'passenger_logs',
        'transport_passengers',
        'route_stops',
        'transport_routes',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        // Nothing to restore. The tables held route and passenger data from a
        // removed feature, and that data cannot be rebuilt from this migration.
    }
};
