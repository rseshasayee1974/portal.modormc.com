<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:45:37 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tags existing cube/compressive test types with test_family = cube_compressive, using the
 * same rule as ConcreteCubeCalculator::supports(). Only rows without a family are touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('mm_qc_test_types', 'test_family')) {
            return;
        }

        // Hardened test types created from the presets keep their own family (by preset code).
        foreach ([
            'FLEXURAL_IS516' => 'flexural', 'SPLIT_TENSILE_IS5816' => 'split_tensile', 'CORE_IS516_P4' => 'core',
            'REBOUND_IS516_P5' => 'rebound', 'UPV_IS516_P5' => 'upv', 'WATER_PERM_EN12390_8' => 'water_permeability',
            'RCPT_ASTM_C1202' => 'rcpt',
        ] as $code => $family) {
            DB::table('mm_qc_test_types')->whereNull('test_family')->where('code', $code)->update(['test_family' => $family]);
        }

        DB::table('mm_qc_test_types')
            ->whereNull('test_family')
            ->select('id', 'name', 'code', 'category')
            ->orderBy('id')
            ->chunkById(200, function ($types) {
                foreach ($types as $type) {
                    $name = strtolower(($type->name ?? '').' '.($type->code ?? ''));
                    $isCube = !preg_match('/flexur|slump|tensile|beam|cement|aggregate/', $name)
                        && ($type->category === 'Concrete' || str_contains($name, 'cube') || str_contains($name, 'compressive'));
                    if ($isCube) {
                        DB::table('mm_qc_test_types')->where('id', $type->id)->update(['test_family' => 'cube_compressive']);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('mm_qc_test_types', 'test_family')) {
            DB::table('mm_qc_test_types')->where('test_family', 'cube_compressive')->update(['test_family' => null]);
        }
    }
};
