<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('precinto_damage_reports')) {
            return;
        }

        Schema::table('precinto_damage_reports', function (Blueprint $table) {
            if (!Schema::hasColumn('precinto_damage_reports', 'type')) {
                $table->string('type', 20)->default('DANADO')->after('serial');
            }

            if (!Schema::hasColumn('precinto_damage_reports', 'document_path')) {
                $table->string('document_path')->nullable()->after('notes');
            }

            if (!Schema::hasColumn('precinto_damage_reports', 'document_name')) {
                $table->string('document_name')->nullable()->after('document_path');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('precinto_damage_reports')) {
            return;
        }

        Schema::table('precinto_damage_reports', function (Blueprint $table) {
            foreach (['document_name', 'document_path', 'type'] as $column) {
                if (Schema::hasColumn('precinto_damage_reports', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
