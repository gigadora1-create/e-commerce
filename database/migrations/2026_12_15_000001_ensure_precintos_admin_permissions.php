<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = collect([
            'precintos.ver',
            'precintos.registrar',
            'precintos.traslados',
            'precintos.salida_regional',
            'precintos.conteos',
            'precintos.importar',
            'precintos.administrar',
        ])->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['PRECINTOS_ADMIN', 'PRECINTOS ADMIN'])
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissions));

        Role::findOrCreate('PRECINTOS_ADMIN', 'web')
            ->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the synchronized permissions on rollback.
    }
};
