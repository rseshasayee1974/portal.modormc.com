<?php

/*
Author: ragul-onemodo
Created: 2026-12-01 12:53:36 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('mm_qc_samples', 'criteria_snapshot')) {
            Schema::table('mm_qc_samples', fn (Blueprint $table) => $table->json('criteria_snapshot')->nullable());
        }
        if (!Schema::hasColumn('mm_qc_test_sets', 'criteria_snapshot')) {
            Schema::table('mm_qc_test_sets', fn (Blueprint $table) => $table->json('criteria_snapshot')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mm_qc_test_sets', 'criteria_snapshot')) {
            Schema::table('mm_qc_test_sets', fn (Blueprint $table) => $table->dropColumn('criteria_snapshot'));
        }
        if (Schema::hasColumn('mm_qc_samples', 'criteria_snapshot')) {
            Schema::table('mm_qc_samples', fn (Blueprint $table) => $table->dropColumn('criteria_snapshot'));
        }
    }
};
