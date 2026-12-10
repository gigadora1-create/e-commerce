<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('precinto_movements')) {
            return;
        }

        Schema::table('precinto_movements', function (Blueprint $table) {
            if (! Schema::hasColumn('precinto_movements', 'regional_received_at')) {
                $table->date('regional_received_at')->nullable()->after('delivered_at');
            }
            if (! Schema::hasColumn('precinto_movements', 'regional_received_by')) {
                $table->foreignId('regional_received_by')->nullable()->after('regional_received_at')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->dropIndex('idx_precinto_regional_receipts');
            $table->dropConstrainedForeignId('regional_received_by');
            $table->dropColumn('regional_received_at');
        });
    }
};
