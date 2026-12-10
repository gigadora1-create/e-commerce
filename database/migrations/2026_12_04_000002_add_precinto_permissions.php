<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private array $permissions = [
        'precintos.ver',
        'precintos.registrar',
        'precintos.traslados',
        'precintos.salida_regional',
        'precintos.conteos',
        'precintos.importar',
        'precintos.administrar',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $created = collect($this->permissions)
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        foreach (['ADMINISTRADOR', 'SUPERADMIN', 'SUPER_ADMIN'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role) {
                $role->givePermissionTo($created);
            }
        }

        // Los roles que ya consultan inventario conservan acceso de solo lectura.
        $readOnlyRoles = Role::permission('inventories.view')->where('guard_name', 'web')->get();
        foreach ($readOnlyRoles as $role) {
            $role->givePermissionTo(Permission::findOrCreate('precintos.ver', 'web'));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Se conservan los permisos para no romper matrices de roles existentes.
    }
};
