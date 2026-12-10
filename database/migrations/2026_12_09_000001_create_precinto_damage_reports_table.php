<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('precinto_damage_reports')) {
            return;
        }

        Schema::create('precinto_damage_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('precinto_id')->constrained('precintos')->cascadeOnDelete();
            $table->string('serial', 120);
            $table->string('reason', 150);
            $table->text('notes')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at');
            $table->timestamps();
            $table->index(['serial', 'reported_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('precinto_damage_reports');
    }
};
