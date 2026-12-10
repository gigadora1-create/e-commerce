<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->dropForeign(['precinto_id']);
            $table->dropUnique('precinto_movements_precinto_id_unique');
            $table->index('precinto_id', 'idx_precinto_movements_precinto');
            $table->foreign('precinto_id')->references('id')->on('precintos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('precinto_movements', function (Blueprint $table) {
            $table->dropForeign(['precinto_id']);
            $table->dropIndex('idx_precinto_movements_precinto');
            $table->unique('precinto_id');
            $table->foreign('precinto_id')->references('id')->on('precintos')->restrictOnDelete();
        });
    }
};
