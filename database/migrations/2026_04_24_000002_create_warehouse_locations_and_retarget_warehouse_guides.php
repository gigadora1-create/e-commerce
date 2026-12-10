<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('warehouse_locations')) {
            Schema::create('warehouse_locations', function (Blueprint $table) {
                $table->id('location_id');
                $table->string('code', 30);
                $table->string('customer', 100)->index();
                $table->string('name', 255);
                $table->string('warehouse', 100)->index();
                $table->string('description', 1000)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('is_storage')->default(false)->index();
                $table->timestamps();

                $table->unique(['customer', 'code']);
                $table->index(['customer', 'warehouse']);
            });
        }

        if (Schema::hasTable('warehouse_guides')) {
            $this->retargetForeignKey('warehouse_guides', 'current_location_id', 'warehouse_locations', 'location_id');
        }

        if (Schema::hasTable('warehouse_guide_movements')) {
            $this->retargetForeignKey('warehouse_guide_movements', 'from_location_id', 'warehouse_locations', 'location_id');
            $this->retargetForeignKey('warehouse_guide_movements', 'to_location_id', 'warehouse_locations', 'location_id');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('warehouse_guide_movements')) {
            Schema::table('warehouse_guide_movements', function (Blueprint $table) {
                try {
                    $table->dropForeign(['from_location_id']);
                } catch (\Throwable $e) {
                }

                try {
                    $table->dropForeign(['to_location_id']);
                } catch (\Throwable $e) {
                }
            });

            Schema::table('warehouse_guide_movements', function (Blueprint $table) {
                $table->foreign('from_location_id')
                    ->references('location_id')
                    ->on('locations')
                    ->nullOnDelete();

                $table->foreign('to_location_id')
                    ->references('location_id')
                    ->on('locations')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('warehouse_guides')) {
            Schema::table('warehouse_guides', function (Blueprint $table) {
                try {
                    $table->dropForeign(['current_location_id']);
                } catch (\Throwable $e) {
                }
            });

            Schema::table('warehouse_guides', function (Blueprint $table) {
                $table->foreign('current_location_id')
                    ->references('location_id')
                    ->on('locations')
                    ->nullOnDelete();
            });
        }

        Schema::dropIfExists('warehouse_locations');
    }

    private function retargetForeignKey(string $table, string $column, string $referencedTable, string $referencedColumn): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        // Imported historical rows can point to the old locations table. Keep the
        // denormalized code/name snapshot and clear only the invalid FK value.
        DB::statement(
            "UPDATE `{$table}` AS child
             LEFT JOIN `{$referencedTable}` AS target
               ON child.`{$column}` = target.`{$referencedColumn}`
             SET child.`{$column}` = NULL
             WHERE child.`{$column}` IS NOT NULL
               AND target.`{$referencedColumn}` IS NULL"
        );

        $constraints = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->pluck('CONSTRAINT_NAME')
            ->unique();

        foreach ($constraints as $constraint) {
            $isTarget = DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', $table)
                ->where('CONSTRAINT_NAME', $constraint)
                ->where('REFERENCED_TABLE_NAME', $referencedTable)
                ->where('REFERENCED_COLUMN_NAME', $referencedColumn)
                ->exists();

            if (! $isTarget) {
                DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
            }
        }

        $targetExists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->where('REFERENCED_TABLE_NAME', $referencedTable)
            ->where('REFERENCED_COLUMN_NAME', $referencedColumn)
            ->exists();

        if (! $targetExists) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $referencedTable, $referencedColumn): void {
                $blueprint->foreign($column)
                    ->references($referencedColumn)
                    ->on($referencedTable)
                    ->nullOnDelete();
            });
        }
    }
};
