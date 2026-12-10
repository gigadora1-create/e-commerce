<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('precinto_purchases', function (Blueprint $table) {
            $table->string('status', 20)->default('ABIERTA')->after('type');
            $table->timestamp('closed_at')->nullable()->after('status');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->index('status');
        });

        Schema::create('precinto_purchase_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('precinto_purchases')->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('code', 80);
            $table->string('status', 20)->default('ABIERTA');
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['purchase_id', 'code'], 'uq_precinto_groups_purchase_code');
            $table->index(['status', 'type']);
        });

        Schema::table('precintos', function (Blueprint $table) {
            $table->foreignId('purchase_group_id')->nullable()->after('package_id')->constrained('precinto_purchase_groups')->nullOnDelete();
            $table->string('storage_zone', 20)->default('REGIONAL')->after('current_city_id');
            $table->index(['storage_zone', 'status', 'current_city_id'], 'idx_precintos_storage');
        });
    }

    public function down(): void
    {
        Schema::table('precintos', function (Blueprint $table) {
            $table->dropIndex('idx_precintos_storage');
            $table->dropConstrainedForeignId('purchase_group_id');
            $table->dropColumn('storage_zone');
        });
        Schema::dropIfExists('precinto_purchase_groups');
        Schema::table('precinto_purchases', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['status', 'closed_at']);
        });
    }
};
