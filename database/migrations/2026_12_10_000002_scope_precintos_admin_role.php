<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $role = Role::findOrCreate('PRECINTOS_ADMIN', 'web');
        $permissions = collect([
            'precintos.ver',
            'precintos.registrar',
            'precintos.traslados',
            'precintos.salida_regional',
            'precintos.conteos',
            'precintos.importar',
            'precintos.administrar',
        ])->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        // Keep this role self-contained: it must not inherit other modules.
        $role->syncPermissions($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permissions intact on rollback to avoid revoking later changes.
    }
};
