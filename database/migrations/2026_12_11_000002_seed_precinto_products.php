<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('precinto_products')) {
            return;
        }

        $products = [
            'P_BOTELLA' => [
                'description' => 'PRECINTO BOTELLA',
                'packaging_type' => 'CAJA',
            ],
            'P_CORREA' => [
                'description' => 'PRECINTO CORREA',
                'packaging_type' => 'BOLSA',
            ],
        ];

        foreach ($products as $code => $values) {
            $existing = DB::table('precinto_products')->where('code', $code)->first();

            if ($existing) {
                DB::table('precinto_products')
                    ->where('id', $existing->id)
                    ->update($values + ['is_active' => true, 'updated_at' => now()]);
                continue;
            }

            DB::table('precinto_products')->insert($values + [
                'code' => $code,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep the base products because existing purchases may reference them.
    }
};
