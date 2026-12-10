<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createIfMissing('precinto_products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('description');
            $table->string('packaging_type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('is_active');
        });

        $this->createIfMissing('precinto_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('precinto_products')->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'name'], 'uq_precinto_packages_product_name');
            $table->index('name');
        });

        $this->createIfMissing('precinto_vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate', 20)->unique();
            $table->string('driver')->nullable();
            $table->string('document_number', 30)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('typology')->nullable();
            $table->string('status', 30)->nullable();
            $table->integer('customer_id')->nullable();
            $table->integer('city_id')->nullable();
            $table->timestamps();

            $table->index('city_id');
            $table->index('customer_id');
            $table->foreign('customer_id')
                ->references('customer_id')
                ->on('customers')
                ->nullOnDelete();
            $table->foreign('city_id')
                ->references('city_id')
                ->on('cities')
                ->nullOnDelete();
        });

        $this->createIfMissing('precinto_requesters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->integer('city_id')->nullable();
            $table->timestamps();

            $table->index('city_id');
            $table->foreign('city_id')
                ->references('city_id')
                ->on('cities')
                ->nullOnDelete();
        });

        $this->createIfMissing('precintos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('precinto_products')->restrictOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('precinto_packages')->nullOnDelete();
            $table->string('serial', 100);
            $table->string('serial_normalized', 100);
            $table->string('status', 20)->default('DISPONIBLE');
            $table->integer('current_city_id')->nullable();
            $table->boolean('no_custody')->default(false);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'serial_normalized'], 'uq_precintos_product_serial');
            $table->index('serial_normalized');
            $table->index(['status', 'current_city_id']);
            $table->index('package_id');
            $table->foreign('current_city_id')
                ->references('city_id')
                ->on('cities')
                ->nullOnDelete();
        });

        $this->createIfMissing('precinto_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('precinto_products')->restrictOnDelete();
            $table->integer('city_id');
            $table->date('date');
            $table->string('type', 30)->default('COMPRA');
            $table->unsignedInteger('quantity');
            $table->string('serial_from', 100)->nullable();
            $table->string('serial_to', 100)->nullable();
            $table->string('person', 150)->nullable();
            $table->boolean('audit')->default(false);
            $table->text('notes')->nullable();
            $table->string('import_key', 191)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'city_id', 'date']);
            $table->index('date');
            $table->foreign('city_id')
                ->references('city_id')
                ->on('cities')
                ->restrictOnDelete();
        });

        $this->createIfMissing('precinto_movements', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('precinto_id')->unique()->constrained('precintos')->restrictOnDelete();
            $table->foreignId('requester_id')->nullable()->constrained('precinto_requesters')->nullOnDelete();
            $table->string('requester_name', 150)->nullable();
            $table->string('authorized_by', 150)->nullable();
            $table->integer('origin_city_id');
            $table->integer('destination_city_id');
            $table->string('role', 20);
            $table->integer('customer_id')->nullable();
            $table->string('vehicle_plate', 20)->nullable();
            $table->integer('city_out_id')->nullable();
            $table->date('delivered_at')->nullable();
            $table->string('route_origin', 255)->nullable();
            $table->string('route_destination', 255)->nullable();
            $table->boolean('support_returned')->default(false);
            $table->date('support_received_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('source_notes')->nullable();
            $table->json('data_issues')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('date');
            $table->index('role');
            $table->index('destination_city_id');
            $table->index('city_out_id');
            $table->index('customer_id');
            $table->index('vehicle_plate');
            $table->index('support_returned');
            $table->index(['origin_city_id', 'destination_city_id'], 'idx_precinto_movements_cities');
            $table->index(['destination_city_id', 'city_out_id'], 'idx_precinto_movements_pending');

            $table->foreign('origin_city_id')
                ->references('city_id')
                ->on('cities')
                ->restrictOnDelete();
            $table->foreign('destination_city_id')
                ->references('city_id')
                ->on('cities')
                ->restrictOnDelete();
            $table->foreign('city_out_id')
                ->references('city_id')
                ->on('cities')
                ->nullOnDelete();
            $table->foreign('customer_id')
                ->references('customer_id')
                ->on('customers')
                ->nullOnDelete();
        });

        $this->createIfMissing('precinto_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('precinto_products')->restrictOnDelete();
            $table->integer('city_id');
            $table->date('date');
            $table->integer('quantity');
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'city_id', 'date'], 'uq_precinto_counts_product_city_date');
            $table->index('date');
            $table->foreign('city_id')
                ->references('city_id')
                ->on('cities')
                ->restrictOnDelete();
        });

        $this->createIfMissing('precinto_imports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->default('EXCEL');
            $table->string('file');
            $table->string('original_file')->nullable();
            $table->string('file_hash', 64)->nullable();
            $table->string('status', 30)->default('PROCESANDO');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_rows')->default(0);
            $table->unsignedInteger('updated_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('warning_rows')->default(0);
            $table->boolean('dry_run')->default(false);
            $table->json('report')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('file_hash');
            $table->index('created_at');
        });

        $this->createIfMissing('precinto_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('precinto_imports')->cascadeOnDelete();
            $table->string('sheet', 100)->nullable();
            $table->unsignedInteger('row')->nullable();
            $table->string('column', 100)->nullable();
            $table->string('value', 500)->nullable();
            $table->text('message');
            $table->string('severity', 20)->default('ERROR');
            $table->timestamps();

            $table->index(['import_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('precinto_import_errors');
        Schema::dropIfExists('precinto_imports');
        Schema::dropIfExists('precinto_counts');
        Schema::dropIfExists('precinto_movements');
        Schema::dropIfExists('precinto_purchases');
        Schema::dropIfExists('precintos');
        Schema::dropIfExists('precinto_requesters');
        Schema::dropIfExists('precinto_vehicles');
        Schema::dropIfExists('precinto_packages');
        Schema::dropIfExists('precinto_products');
    }

    private function createIfMissing(string $tableName, \Closure $definition): void
    {
        if (! Schema::hasTable($tableName)) {
            Schema::create($tableName, $definition);
        }
    }
};
