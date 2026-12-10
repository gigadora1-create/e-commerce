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
            if (! Schema::hasColumn('precinto_movements', 'support_file_path')) {
                $table->string('support_file_path')->nullable()->after('support_received_at');
            }
            if (! Schema::hasColumn('precinto_movements', 'support_file_name')) {
                $table->string('support_file_name')->nullable()->after('support_file_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->dropColumn(['support_file_path', 'support_file_name']);
        });
    }
};
