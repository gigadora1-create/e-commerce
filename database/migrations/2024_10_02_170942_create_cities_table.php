<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cities') || Schema::hasColumn('cities', 'city_store')) {
            return;
        }

        Schema::table('cities', function (Blueprint $table) {
            $table->string('city_store')->after('city_name')->unique();
        });
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn('city_store');
        });
    }
};
