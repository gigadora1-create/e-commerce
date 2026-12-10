<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('inventories') && Schema::hasColumn('inventories', 'id')) {
            Schema::table('inventories', function (Blueprint $table) {
                $table->bigIncrements('id')->change();
            });
        }

        if (Schema::hasTable('item_locations') && Schema::hasColumn('item_locations', 'id')) {
            Schema::table('item_locations', function (Blueprint $table) {
                $table->bigIncrements('id')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });

        Schema::table('item_locations', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
    }
};
