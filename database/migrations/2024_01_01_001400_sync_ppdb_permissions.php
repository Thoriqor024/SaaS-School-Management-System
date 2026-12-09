<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Existing installs were seeded before PPDB permissions existed, so no role
     * could see the PPDB menu. Add the permissions and attach them to the roles
     * that must have them.
     */
    public function up(): void
    {
        $permissions = [
            ['View PPDB monitoring', 'ppdb.view'],
            ['Manage PPDB target schools & imports', 'ppdb.manage'],
            ['Submit PPDB visit check-ins', 'ppdb.visit'],
        ];

        foreach ($permissions as [$name, $slug]) {
            Permission::updateOrCreate(['slug' => $slug], ['name' => $name, 'group' => 'ppdb']);
        }

        $ppdbPermissionIds = Permission::whereIn('slug', ['ppdb.view', 'ppdb.manage', 'ppdb.visit'])->pluck('id');

        Role::whereIn('slug', ['super_admin', 'school_admin'])->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching($ppdbPermissionIds));

        $officer = Role::firstOrCreate(
            ['slug' => 'ppdb_officer'],
            [
                'name' => 'Petugas PPDB',
                'description' => 'Field officer: geotagged visit check-ins for assigned feeder schools.',
                'level' => 60,
                'is_system' => true,
            ],
        );

        $officer->permissions()->syncWithoutDetaching(
            Permission::whereIn('slug', ['dashboard.view', 'ppdb.view', 'ppdb.visit', 'students.view'])->pluck('id'),
        );
    }

    public function down(): void
    {
        // The permissions belong to the module; removing them would break PPDB access.
    }
};
