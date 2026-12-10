<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customers')
            || !Schema::hasColumn('customers', 'customer_type')
            || !Schema::hasColumn('customers', 'is_warehouse_client')) {
            return;
        }

        $customers = [
            'yeimy.garzon@glecolombia.com' => [
                'name' => 'SKYONE',
                'phone' => '3143354002',
                'address' => 'ESTADOS UNIDOS',
                'customer_type' => 'NORMAL',
                'is_warehouse_client' => false,
            ],
            'juan.ramirez@glecolombia.com' => [
                'name' => 'CARGOSMART',
                'phone' => '3214483011',
                'address' => 'AVENIDA CARRERA 70',
                'customer_type' => 'BODEGAJE',
                'is_warehouse_client' => true,
            ],
            'prueba@glecolombia.com' => [
                'name' => 'Easy go cargo',
                'phone' => '987654321',
                'address' => 'CR 70 NUMERO 48 45',
                'customer_type' => 'BODEGAJE',
                'is_warehouse_client' => true,
            ],
        ];

        DB::transaction(function () use ($customers): void {
            foreach ($customers as $email => $values) {
                DB::table('customers')
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->update($values + ['updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        // Keep the corrected customer classification on rollback.
    }
};
