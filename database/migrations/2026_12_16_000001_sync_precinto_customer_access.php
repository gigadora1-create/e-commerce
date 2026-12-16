<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $permissions = collect(['customers.view', 'customers.manage'])
                ->map(fn ($name) => Permission::findOrCreate($name, 'web'));
            $roles = Role::where('guard_name', 'web')
                ->whereIn('name', ['PRECINTOS_ADMIN', 'PRECINTOS ADMIN'])->get();
            foreach ($roles as $role) {
                $role->givePermissionTo($permissions);
            }

            // Only the deployment carrying the approved snapshot imports data.
            $payload = getenv('CUSTOMERS_SYNC_20261216');
            if (!$payload) {
                return;
            }
            if (hash('sha256', $payload) !== 'a11c5d60fa9f0afdaf68516e456418321667f623a22eb4168bcf16b1e9d428e4') {
                throw new RuntimeException('Invalid customer snapshot');
            }
            $rows = json_decode(gzdecode(base64_decode($payload, true)), true, 512, JSON_THROW_ON_ERROR);
            $inserted = $existing = $conflicts = 0;
            foreach ($rows as $row) {
                $name = trim($row['name']);
                if (DB::table('customers')->whereRaw('TRIM(name) = ?', [$name])->exists()) {
                    $existing++;
                    continue;
                }
                if (trim($row['email']) !== '' && DB::table('customers')->where('email', $row['email'])->exists()) {
                    $conflicts++;
                    continue;
                }
                DB::table('customers')->insert($row + [
                    'is_warehouse_client' => $row['customer_type'] === 'BODEGAJE',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $inserted++;
            }
            printf("Customers sync: roles=%d inserted=%d existing=%d conflicts=%d total=%d\n",
                $roles->count(), $inserted, $existing, $conflicts, DB::table('customers')->count());
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep shared customers and permissions that may already have been in use.
    }
};
