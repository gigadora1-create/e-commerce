<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('warehouse_locations')) {
            return;
        }

        if ($this->indexExists('warehouse_locations_customer_code_unique')) {
            DB::statement('ALTER TABLE `warehouse_locations` DROP INDEX `warehouse_locations_customer_code_unique`');
        }

        if (!$this->indexExists('warehouse_locations_customer_warehouse_code_unique')) {
            DB::statement('ALTER TABLE `warehouse_locations` ADD UNIQUE INDEX `warehouse_locations_customer_warehouse_code_unique` (`customer`, `warehouse`, `code`)');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('warehouse_locations')) {
            return;
        }

        if ($this->indexExists('warehouse_locations_customer_warehouse_code_unique')) {
            DB::statement('ALTER TABLE `warehouse_locations` DROP INDEX `warehouse_locations_customer_warehouse_code_unique`');
        }

        if (!$this->indexExists('warehouse_locations_customer_code_unique')) {
            DB::statement('ALTER TABLE `warehouse_locations` ADD UNIQUE INDEX `warehouse_locations_customer_code_unique` (`customer`, `code`)');
        }
    }

    private function indexExists(string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'warehouse_locations')
            ->where('index_name', $index)
            ->exists();
    }
};
