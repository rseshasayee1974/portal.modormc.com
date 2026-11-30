<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 12:43:32 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fresh concrete readings at sampling (IS 1199): specified slump, wet density and air content.
 * Additive, nullable columns; slump and concrete temperature already exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_qc_samples', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_qc_samples', 'specified_slump_mm')) {
                $table->decimal('specified_slump_mm', 6, 2)->nullable()->after('slump_mm');
            }
            if (!Schema::hasColumn('mm_qc_samples', 'fresh_density_kg_m3')) {
                $table->decimal('fresh_density_kg_m3', 8, 2)->nullable()->after('ambient_temp_c');
            }
            if (!Schema::hasColumn('mm_qc_samples', 'air_content_pct')) {
                $table->decimal('air_content_pct', 5, 2)->nullable()->after('fresh_density_kg_m3');
            }
            if (!Schema::hasColumn('mm_qc_samples', 'air_entrained')) {
                $table->boolean('air_entrained')->default(false)->after('air_content_pct');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mm_qc_samples', function (Blueprint $table) {
            foreach (['specified_slump_mm', 'fresh_density_kg_m3', 'air_content_pct', 'air_entrained'] as $column) {
                if (Schema::hasColumn('mm_qc_samples', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
