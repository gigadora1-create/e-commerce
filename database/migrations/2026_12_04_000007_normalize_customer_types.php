<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'customer_type')) {
            return;
        }

        // Existing clients start as unclassified; the administrator can classify them manually.
        DB::table('customers')->update(['customer_type' => 'NO_APLICA']);
    }

    public function down(): void
    {
        if (!Schema::hasColumn('customers', 'customer_type')) {
            return;
        }

        DB::table('customers')
            ->where('is_warehouse_client', true)
            ->update(['customer_type' => 'BODEGAJE']);

        DB::table('customers')
            ->where('is_warehouse_client', false)
            ->update(['customer_type' => 'NORMAL']);
    }
};
