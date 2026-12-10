<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->string('support_file_path')->nullable()->after('support_received_at');
            $table->string('support_file_name')->nullable()->after('support_file_path');
        });
    }

    public function down(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->dropColumn(['support_file_path', 'support_file_name']);
        });
    }
};
