<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->string('source_hash', 64)->nullable()->unique('uq_precinto_movements_source_hash')->after('source_notes');
        });
    }

    public function down(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->dropUnique('uq_precinto_movements_source_hash');
            $table->dropColumn('source_hash');
        });
    }
};
