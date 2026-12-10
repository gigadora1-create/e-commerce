<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->repairIdColumn('inventories');
        $this->repairIdColumn('item_locations');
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

    private function repairIdColumn(string $table): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id')) {
            return;
        }

        $column = DB::selectOne("SHOW COLUMNS FROM `{$table}` WHERE Field = 'id'");
        $primary = DB::selectOne("SHOW INDEX FROM `{$table}` WHERE Key_name = 'PRIMARY' AND Column_name = 'id'");
        $isAutoIncrement = $column && str_contains(strtolower((string) ($column->Extra ?? '')), 'auto_increment');

        if ($isAutoIncrement) {
            return;
        }

        $definition = "ALTER TABLE `{$table}` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT";
        if ($primary) {
            DB::statement($definition);
            return;
        }

        DB::statement($definition);
        DB::statement("ALTER TABLE `{$table}` ADD PRIMARY KEY (`id`)");
    }
};
