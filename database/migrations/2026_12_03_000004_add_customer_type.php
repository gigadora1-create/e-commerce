<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'customer_type')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('customer_type', 20)->default('NO_APLICA')->after('is_warehouse_client')->index();
            });
        }

        DB::table('customers')->where('is_warehouse_client', true)->update(['customer_type' => 'BODEGAJE']);
        DB::table('customers')->where('is_warehouse_client', false)->update(['customer_type' => 'NORMAL']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'customer_type')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropIndex(['customer_type']);
                $table->dropColumn('customer_type');
            });
        }
    }
};
