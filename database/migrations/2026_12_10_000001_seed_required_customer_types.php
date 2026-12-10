<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customers')
            || ! Schema::hasColumn('customers', 'customer_type')
            || ! Schema::hasColumn('customers', 'is_warehouse_client')) {
            return;
        }

        $customers = [
            [
                'name' => 'CARGOSMART',
                'email' => 'juan.ramirez@glecolombia.com',
                'phone' => '3214483011',
                'address' => 'AVENIDA CARRERA 70',
                'customer_type' => 'BODEGAJE',
                'is_warehouse_client' => true,
            ],
            [
                'name' => 'Easy go cargo',
                'email' => 'prueba@glecolombia.com',
                'phone' => '987654321',
                'address' => 'CR 70 NUMERO 48 45',
                'customer_type' => 'BODEGAJE',
                'is_warehouse_client' => true,
            ],
            [
                'name' => 'SKYONE',
                'email' => 'Yeimy.garzon@glecolombia.com',
                'phone' => '3143354002',
                'address' => 'ESTADOS UNIDOS',
                'customer_type' => 'NORMAL',
                'is_warehouse_client' => false,
            ],
        ];

        DB::transaction(function () use ($customers): void {
            foreach ($customers as $customer) {
                $email = strtolower($customer['email']);
                $values = [
                    'name' => $customer['name'],
                    'email' => $customer['email'],
                    'phone' => $customer['phone'],
                    'address' => $customer['address'],
                    'customer_type' => $customer['customer_type'],
                    'is_warehouse_client' => $customer['is_warehouse_client'],
                    'updated_at' => now(),
                ];

                $query = DB::table('customers')
                    ->whereRaw('LOWER(email) = ?', [$email]);

                if ($query->exists()) {
                    $query->update($values);
                    continue;
                }

                DB::table('customers')->insert($values + ['created_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('customers')
            || ! Schema::hasColumn('customers', 'customer_type')
            || ! Schema::hasColumn('customers', 'is_warehouse_client')) {
            return;
        }

        DB::table('customers')
            ->whereIn(DB::raw('LOWER(email)'), [
                'juan.ramirez@glecolombia.com',
                'prueba@glecolombia.com',
                'yeimy.garzon@glecolombia.com',
            ])
            ->update([
                'customer_type' => 'NO_APLICA',
                'is_warehouse_client' => false,
                'updated_at' => now(),
            ]);
    }
};
