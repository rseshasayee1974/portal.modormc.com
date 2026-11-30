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
        if (!Schema::hasTable('mm_qc_lab_equipments')) {
            Schema::create('mm_qc_lab_equipments', function (Blueprint $table) {
                $table->engine('InnoDB');
                $table->id();
                $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
                $table->string('code', 50);
                $table->string('name', 150);
                // CTM, FLEXURE, REBOUND_HAMMER, UPV, CURING_TANK, BALANCE, PERMEABILITY, RCPT
                $table->string('equipment_type', 30);
                $table->string('make_model', 150)->nullable();
                $table->string('serial_no', 100)->nullable();
                $table->decimal('capacity', 12, 2)->nullable();
                $table->string('capacity_unit', 30)->nullable();
                $table->decimal('target_temp_min_c', 5, 2)->nullable()->comment('Curing tank lower limit');
                $table->decimal('target_temp_max_c', 5, 2)->nullable()->comment('Curing tank upper limit');
                $table->string('location', 150)->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('remarks')->nullable();
                $table->auditColumns();

                $table->index(['plant_id', 'equipment_type', 'is_active'], 'qc_lab_eq_plant_type_idx');
                $table->index(['plant_id', 'code'], 'qc_lab_eq_plant_code_idx');
            });
        }

        if (!Schema::hasTable('mm_qc_equipment_calibrations')) {
            Schema::create('mm_qc_equipment_calibrations', function (Blueprint $table) {
                $table->engine('InnoDB');
                $table->id();
                $table->foreignId('equipment_id')->constrained('mm_qc_lab_equipments')->cascadeOnDelete();
                $table->date('calibrated_on');
                $table->date('valid_until');
                $table->string('agency', 150)->nullable();
                $table->string('certificate_no', 100)->nullable();
                $table->string('certificate_path')->nullable();
                $table->string('result', 20)->default('pass'); // pass, fail, conditional
                $table->text('remarks')->nullable();
                $table->auditColumns();

                $table->index(['equipment_id', 'valid_until'], 'qc_eq_cal_equipment_valid_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_qc_equipment_calibrations');
        Schema::dropIfExists('mm_qc_lab_equipments');
    }
};
