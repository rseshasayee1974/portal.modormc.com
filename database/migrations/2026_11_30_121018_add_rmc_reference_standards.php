<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 12:10:18 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the RMC reference standards (BIS RMC checklist / plant QC requirements) and the
 * standards cited by the hardened concrete tests to the shared QC standards master.
 * Existing rows are never changed; a code that already exists is skipped.
 */
return new class extends Migration
{
    private const STANDARDS = [
        ['IS 4926', 'Ready-Mixed Concrete - Code of Practice', 'BIS', '2003', 'Specification for production, delivery and quality control of ready-mixed concrete.'],
        ['IS 383', 'Coarse and Fine Aggregate for Concrete - Specification', 'BIS', '2016', 'Requirements for natural and manufactured coarse and fine aggregates.'],
        ['IS 9103', 'Concrete Admixtures - Specification', 'BIS', '1999', 'Requirements for chemical admixtures for concrete.'],
        ['IS 10262', 'Concrete Mix Proportioning - Guidelines', 'BIS', '2019', 'Method for proportioning concrete mixes, including target mean strength.'],
        ['IS 12269', 'Ordinary Portland Cement, 53 Grade - Specification', 'BIS', '2013', 'Requirements for 53-grade ordinary Portland cement.'],
        ['IS 5816', 'Splitting Tensile Strength of Concrete - Method of Test', 'BIS', '1999', 'Splitting tensile strength of cylindrical concrete specimens.'],
        ['IS 13311 (Part 1)', 'Non-Destructive Testing of Concrete - Ultrasonic Pulse Velocity', 'BIS', '1992', 'Ultrasonic pulse velocity method for in-situ concrete quality.'],
        ['IS 13311 (Part 2)', 'Non-Destructive Testing of Concrete - Rebound Hammer', 'BIS', '1992', 'Rebound hammer method for in-situ concrete surface hardness.'],
        ['EN 12390-8', 'Testing Hardened Concrete - Depth of Penetration of Water under Pressure', 'CEN', '2019', 'Water permeability by depth of penetration under pressure.'],
        ['ASTM C1202', 'Electrical Indication of Concrete Ability to Resist Chloride Ion Penetration', 'ASTM', null, 'Rapid chloride penetration test (charge passed).'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('mm_qc_standards')) {
            return;
        }
        $now = now();
        foreach (self::STANDARDS as [$code, $name, $organization, $year, $description]) {
            $exists = DB::table('mm_qc_standards')->whereNull('plant_id')->where('code', $code)->exists();
            if ($exists) {
                continue;
            }
            DB::table('mm_qc_standards')->insert([
                'plant_id' => null, 'code' => $code, 'name' => $name, 'organization' => $organization,
                'edition_year' => $year, 'description' => $description, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('mm_qc_standards')) {
            return;
        }
        // Keep any standard already chosen on a product / grade configuration.
        $used = Schema::hasTable('mm_qc_product_grade_configs')
            ? DB::table('mm_qc_product_grade_configs')->whereNotNull('standard_id')->pluck('standard_id')
            : collect();
        DB::table('mm_qc_standards')->whereNull('plant_id')
            ->whereIn('code', array_column(self::STANDARDS, 0))
            ->whereNotIn('id', $used)
            ->delete();
    }
};
