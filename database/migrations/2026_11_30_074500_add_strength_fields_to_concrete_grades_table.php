<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:45:36 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_concrete_grades', function (Blueprint $table) {
            if (!Schema::hasColumn('mm_concrete_grades', 'characteristic_strength_mpa')) {
                $table->decimal('characteristic_strength_mpa', 6, 2)->nullable()->after('aggregate_ratio')
                    ->comment('fck - 28 day characteristic compressive strength');
            }
            if (!Schema::hasColumn('mm_concrete_grades', 'assumed_sd_mpa')) {
                $table->decimal('assumed_sd_mpa', 5, 2)->nullable()->after('characteristic_strength_mpa')
                    ->comment('Assumed standard deviation used until enough results establish one');
            }
        });

        // Backfill fck and assumed SD from grade names such as "M25" / "STD-M25".
        DB::table('mm_concrete_grades')
            ->whereNull('characteristic_strength_mpa')
            ->select('id', 'name', 'concrete_code')
            ->orderBy('id')
            ->chunkById(200, function ($grades) {
                foreach ($grades as $grade) {
                    $source = trim(($grade->name ?? '').' '.($grade->concrete_code ?? ''));
                    if (!preg_match('/\bM\s*-?\s*(\d{2,3})\b/i', $source, $m)) {
                        continue;
                    }
                    $fck = (int) $m[1];
                    if ($fck < 5 || $fck > 150) {
                        continue;
                    }
                    DB::table('mm_concrete_grades')->where('id', $grade->id)->update([
                        'characteristic_strength_mpa' => $fck,
                        'assumed_sd_mpa' => $fck <= 15 ? 3.5 : ($fck <= 25 ? 4.0 : 5.0),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('mm_concrete_grades', function (Blueprint $table) {
            foreach (['assumed_sd_mpa', 'characteristic_strength_mpa'] as $column) {
                if (Schema::hasColumn('mm_concrete_grades', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
