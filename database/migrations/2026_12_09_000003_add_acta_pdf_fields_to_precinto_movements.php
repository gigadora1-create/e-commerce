<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            if (!Schema::hasColumn('precinto_movements', 'acta_pdf_file_path')) {
                $table->string('acta_pdf_file_path')->nullable()->after('acta_file_name');
            }
            if (!Schema::hasColumn('precinto_movements', 'acta_pdf_file_name')) {
                $table->string('acta_pdf_file_name')->nullable()->after('acta_pdf_file_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('precinto_movements', 'acta_pdf_file_name')) $columns[] = 'acta_pdf_file_name';
            if (Schema::hasColumn('precinto_movements', 'acta_pdf_file_path')) $columns[] = 'acta_pdf_file_path';
            if ($columns !== []) $table->dropColumn($columns);
        });
    }
};
