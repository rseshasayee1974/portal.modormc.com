<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:45:36 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mm_qc_curing_logs')) {
            return;
        }

        Schema::create('mm_qc_curing_logs', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('mm_qc_lab_equipments')->cascadeOnDelete();
            $table->dateTime('logged_at');
            $table->decimal('water_temp_c', 5, 2);
            $table->boolean('within_range')->default(true);
            $table->foreignId('logged_by')->nullable()->constrained('mm_users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->auditColumns();

            $table->index(['equipment_id', 'logged_at'], 'qc_curing_log_tank_time_idx');
            $table->index(['plant_id', 'logged_at'], 'qc_curing_log_plant_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_qc_curing_logs');
    }
};
