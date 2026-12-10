<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('supply_requests', 'supplier_name')) {
            Schema::table('supply_requests', function (Blueprint $table): void {
                $table->dropColumn('supplier_name');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('supply_requests', 'supplier_name')) {
            Schema::table('supply_requests', function (Blueprint $table): void {
                $table->string('supplier_name')->nullable()->after('supply_client_id')->index();
            });
        }
    }
};
