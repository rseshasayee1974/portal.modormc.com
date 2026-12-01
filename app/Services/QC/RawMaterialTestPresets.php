<?php

/*
Author: ragul-onemodo
Created: 2026-12-01 15:24:37 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\QC\QcTestParameter;

/**
 * Raw material test presets for cement (specific gravity), fine aggregate,
 * coarse aggregate, mixing water and admixtures.
 *
 * Keys are "<PREFIX>_<QC TEST TYPE>", where PREFIX matches the raw material
 * subtype chosen in the test type form (see RAW_MATERIAL_PREFIXES in
 * TestTypeForm.vue): CEMENT, FA, CA, WATER, ADMIX.
 *
 * Acceptance limits are set only where IS 383, IS 456 or IS 9103 give one; the
 * description names the clause and any alternative limit (e.g. Zone I/III/IV
 * sand, wearing surfaces, PCC water). Other results are calculated without a
 * pass/fail rule. Plants can edit limits after loading a preset. Verify the
 * values against the editions your plants follow before relying on them.
 */
class RawMaterialTestPresets
{
    public static function all(): array
    {
        $in = fn (string $name, string $code, string $unit, array $extra = []) => array_merge([
            'name' => $name, 'code' => $code, 'data_type' => 'decimal', 'unit' => $unit, 'scope' => 'test',
            'is_required' => true, 'is_calculated' => false,
        ], $extra);
        $calc = fn (string $name, string $code, string $unit, string $formula, string $expression, array $extra = []) => array_merge([
            'name' => $name, 'code' => $code, 'data_type' => 'decimal', 'unit' => $unit, 'scope' => 'test',
            'is_required' => false, 'is_calculated' => true, 'formula' => $formula, 'formula_expression' => $expression,
        ], $extra);
        $range = fn (float $min, float $max) => ['rule_type' => QcTestParameter::RULE_TYPE_RANGE, 'min_value' => $min, 'max_value' => $max];
        $atMost = fn (float $max) => ['rule_type' => QcTestParameter::RULE_TYPE_LESS_THAN_OR_EQUAL, 'max_value' => $max];
        $atLeast = fn (float $min) => ['rule_type' => QcTestParameter::RULE_TYPE_GREATER_THAN_OR_EQUAL, 'min_value' => $min];

        $preset = fn (string $name, string $qcType, string $standard, string $unit, string $description, array $parameters) => [
            'name' => $name,
            'category' => 'Raw Material',
            'qc_test_type' => $qcType,
            'standard' => $standard,
            'unit' => $unit,
            'specimen_count' => 1,
            'specimen_shape' => 'None',
            'specimen_dimensions' => null,
            'description' => $description,
            'parameters' => array_map(
                fn (array $parameter, int $index) => $parameter + ['display_order' => $index + 1],
                $parameters,
                array_keys($parameters)
            ),
        ];

        // Pycnometer / wire-basket method shared by both aggregates (IS 2386 Part 3).
        $specificGravity = fn (string $material, bool $basket) => [
            $basket
                ? $in('Basket + Sample in Water (A1)', 'A1_WT', 'g')
                : $in('Pycnometer + Sample + Water (A)', 'A1_WT', 'g'),
            $basket
                ? $in('Empty Basket in Water (A2)', 'A2_WT', 'g')
                : $in('Pycnometer + Water (B)', 'A2_WT', 'g'),
            $in('Saturated Surface-Dry Sample in Air (C)', 'SSD_WT', 'g'),
            $in('Oven-Dry Sample (D)', 'DRY_WT', 'g'),
            $calc('Weight of Sample in Water', 'SUB_WT', 'g', 'A1_WT - A2_WT', $basket ? 'A1 - A2' : 'A - B'),
            $calc("Specific Gravity (oven-dry) of {$material}", 'SG_DRY', 'ratio', 'DRY_WT / (SSD_WT - SUB_WT)', 'D / (C - weight in water)'),
            $calc("Specific Gravity (SSD) of {$material}", 'SG_SSD', 'ratio', 'SSD_WT / (SSD_WT - SUB_WT)', 'C / (C - weight in water)'),
            $calc("Apparent Specific Gravity of {$material}", 'SG_APP', 'ratio', 'DRY_WT / (DRY_WT - SUB_WT)', 'D / (D - weight in water)'),
            $calc('Water Absorption', 'ABSORPTION', '%', '(SSD_WT - DRY_WT) / DRY_WT * 100', '(C - D) / D × 100'),
        ];

        $waterAbsorption = fn () => [
            $in('Saturated Surface-Dry Sample (C)', 'SSD_WT', 'g'),
            $in('Oven-Dry Sample (D)', 'DRY_WT', 'g'),
            $calc('Water Absorption', 'ABSORPTION', '%', '(SSD_WT - DRY_WT) / DRY_WT * 100', '(C - D) / D × 100'),
        ];

        // Gravimetric residue in mg/l from dish weights in g and sample volume in ml.
        $mgPerLitre = '* 1000000 / SAMPLE_ML';

        return [
            // ── CEMENT ────────────────────────────────────────────────────────────
            'CEMENT_SPECIFIC_GRAVITY' => $preset(
                'Cement Specific Gravity (Le Chatelier Flask)', 'SPECIFIC_GRAVITY', 'IS 4031 (Part 11)', 'ratio',
                'Specific gravity of cement by displacement of kerosene in a Le Chatelier flask: SG = mass of cement / displaced volume. Typically 3.10–3.15 for OPC; IS 269 sets no limit, so no pass/fail rule is applied.',
                [
                    $in('Cement Weight (W)', 'CEMENT_WT', 'g', ['default_value' => '64']),
                    $in('Initial Flask Reading (V1)', 'V1_ML', 'ml'),
                    $in('Final Flask Reading (V2)', 'V2_ML', 'ml'),
                    $calc('Displaced Volume', 'DISP_ML', 'ml', 'V2_ML - V1_ML', 'V2 - V1'),
                    $calc('Specific Gravity', 'SG', 'ratio', 'CEMENT_WT / DISP_ML', 'W / (V2 - V1)'),
                ]
            ),

            // ── FINE AGGREGATE (SAND) ─────────────────────────────────────────────
            'FA_SIEVE_GRADING' => $preset(
                'Fine Aggregate Sieve Analysis & Grading', 'SIEVE_GRADING', 'IS 2386 (Part 1) / IS 383', '%',
                'Dry sieve analysis of sand. Limits are IS 383 Grading Zone II (% passing): 10 mm 100, 4.75 mm 90–100, 2.36 mm 75–100, 1.18 mm 55–90, 600 µm 35–59, 300 µm 8–30, 150 µm 0–10 (0–20 for crushed sand). Change the limits for Zone I, III or IV sand. Fineness modulus is reported without a rule.',
                [
                    $in('Total Sample Weight', 'TOTAL_WT', 'g', ['default_value' => '1000']),
                    $in('Retained on 10 mm', 'R10', 'g'),
                    $in('Retained on 4.75 mm', 'R475', 'g'),
                    $in('Retained on 2.36 mm', 'R236', 'g'),
                    $in('Retained on 1.18 mm', 'R118', 'g'),
                    $in('Retained on 600 µm', 'R600', 'g'),
                    $in('Retained on 300 µm', 'R300', 'g'),
                    $in('Retained on 150 µm', 'R150', 'g'),
                    $calc('Cumulative Retained 10 mm', 'CR10', '%', 'R10 / TOTAL_WT * 100', 'Σ retained up to 10 mm / total × 100'),
                    $calc('Cumulative Retained 4.75 mm', 'CR475', '%', '(R10 + R475) / TOTAL_WT * 100', 'Σ retained up to 4.75 mm / total × 100'),
                    $calc('Cumulative Retained 2.36 mm', 'CR236', '%', '(R10 + R475 + R236) / TOTAL_WT * 100', 'Σ retained up to 2.36 mm / total × 100'),
                    $calc('Cumulative Retained 1.18 mm', 'CR118', '%', '(R10 + R475 + R236 + R118) / TOTAL_WT * 100', 'Σ retained up to 1.18 mm / total × 100'),
                    $calc('Cumulative Retained 600 µm', 'CR600', '%', '(R10 + R475 + R236 + R118 + R600) / TOTAL_WT * 100', 'Σ retained up to 600 µm / total × 100'),
                    $calc('Cumulative Retained 300 µm', 'CR300', '%', '(R10 + R475 + R236 + R118 + R600 + R300) / TOTAL_WT * 100', 'Σ retained up to 300 µm / total × 100'),
                    $calc('Cumulative Retained 150 µm', 'CR150', '%', '(R10 + R475 + R236 + R118 + R600 + R300 + R150) / TOTAL_WT * 100', 'Σ retained up to 150 µm / total × 100'),
                    $calc('Passing 10 mm', 'P10', '%', '100 - CR10', '100 - cumulative retained', $atLeast(100)),
                    $calc('Passing 4.75 mm', 'P475', '%', '100 - CR475', '100 - cumulative retained', $range(90, 100)),
                    $calc('Passing 2.36 mm', 'P236', '%', '100 - CR236', '100 - cumulative retained', $range(75, 100)),
                    $calc('Passing 1.18 mm', 'P118', '%', '100 - CR118', '100 - cumulative retained', $range(55, 90)),
                    $calc('Passing 600 µm', 'P600', '%', '100 - CR600', '100 - cumulative retained', $range(35, 59)),
                    $calc('Passing 300 µm', 'P300', '%', '100 - CR300', '100 - cumulative retained', $range(8, 30)),
                    $calc('Passing 150 µm', 'P150', '%', '100 - CR150', '100 - cumulative retained', $range(0, 10)),
                    $calc('Fineness Modulus', 'FM', 'ratio', '(CR10 + CR475 + CR236 + CR118 + CR600 + CR300 + CR150) / 100', 'Σ cumulative % retained / 100'),
                ]
            ),

            'FA_SILT_CONTENT' => $preset(
                'Fine Aggregate Silt Content (Finer than 75 µm)', 'SILT_CONTENT', 'IS 2386 (Part 1) / IS 383', '%',
                'Material finer than 75 µm by wet sieving: (W1 - W2) / W1 × 100. Limit is 3% for natural (uncrushed) sand per IS 383; use 15% for crushed sand.',
                [
                    $in('Oven-Dry Sample Before Washing (W1)', 'W1_WT', 'g'),
                    $in('Oven-Dry Sample After Washing (W2)', 'W2_WT', 'g'),
                    $calc('Silt Content', 'SILT_PCT', '%', '(W1_WT - W2_WT) / W1_WT * 100', '(W1 - W2) / W1 × 100', $atMost(3)),
                ]
            ),

            'FA_MOISTURE_CONTENT' => $preset(
                'Fine Aggregate Moisture Content', 'MOISTURE_CONTENT', 'IS 2386 (Part 3)', '%',
                'Surface + absorbed moisture by oven drying: (wet - dry) / dry × 100. Used to correct batch water and sand weight, so no pass/fail rule.',
                [
                    $in('Wet Sample Weight', 'WET_WT', 'g'),
                    $in('Oven-Dry Sample Weight', 'DRY_WT', 'g'),
                    $calc('Moisture Content', 'MOISTURE', '%', '(WET_WT - DRY_WT) / DRY_WT * 100', '(Wet - Dry) / Dry × 100'),
                ]
            ),

            'FA_SPECIFIC_GRAVITY' => $preset(
                'Fine Aggregate Specific Gravity (Pycnometer)', 'SPECIFIC_GRAVITY', 'IS 2386 (Part 3)', 'ratio',
                'Specific gravity and water absorption of sand by pycnometer. Typically 2.5–2.9; IS 383 sets no limit, so no pass/fail rule is applied.',
                $specificGravity('Sand', false)
            ),

            'FA_WATER_ABSORPTION' => $preset(
                'Fine Aggregate Water Absorption', 'WATER_ABSORPTION', 'IS 2386 (Part 3)', '%',
                'Water absorption of sand: (SSD - oven-dry) / oven-dry × 100. Used for mix water correction; no pass/fail rule.',
                $waterAbsorption()
            ),

            'FA_BULKING' => $preset(
                'Bulking of Fine Aggregate', 'BULKING', 'IS 2386 (Part 3)', '%',
                'Bulking of moist sand: loose moist height h1 in the cylinder against height h2 after inundation. Bulking = (h1 - h2) / h2 × 100. Used to correct volume batching; no pass/fail rule.',
                [
                    $in('Height of Loose Moist Sand (h1)', 'H1_MM', 'mm'),
                    $in('Height After Inundation (h2)', 'H2_MM', 'mm'),
                    $calc('Bulking', 'BULKING_PCT', '%', '(H1_MM - H2_MM) / H2_MM * 100', '(h1 - h2) / h2 × 100'),
                ]
            ),

            // ── COARSE AGGREGATE ──────────────────────────────────────────────────
            'CA_SIEVE_GRADING' => $preset(
                'Coarse Aggregate Sieve Analysis (20 mm Graded)', 'SIEVE_GRADING', 'IS 2386 (Part 1) / IS 383', '%',
                'Dry sieve analysis of 20 mm nominal graded aggregate. Limits are IS 383 (% passing): 40 mm 100, 20 mm 95–100, 10 mm 25–55, 4.75 mm 0–10. Change sieves and limits for single-sized or other graded aggregate.',
                [
                    $in('Total Sample Weight', 'TOTAL_WT', 'kg', ['default_value' => '25']),
                    $in('Retained on 40 mm', 'R40', 'kg'),
                    $in('Retained on 20 mm', 'R20', 'kg'),
                    $in('Retained on 10 mm', 'R10', 'kg'),
                    $in('Retained on 4.75 mm', 'R475', 'kg'),
                    $calc('Cumulative Retained 40 mm', 'CR40', '%', 'R40 / TOTAL_WT * 100', 'Σ retained up to 40 mm / total × 100'),
                    $calc('Cumulative Retained 20 mm', 'CR20', '%', '(R40 + R20) / TOTAL_WT * 100', 'Σ retained up to 20 mm / total × 100'),
                    $calc('Cumulative Retained 10 mm', 'CR10', '%', '(R40 + R20 + R10) / TOTAL_WT * 100', 'Σ retained up to 10 mm / total × 100'),
                    $calc('Cumulative Retained 4.75 mm', 'CR475', '%', '(R40 + R20 + R10 + R475) / TOTAL_WT * 100', 'Σ retained up to 4.75 mm / total × 100'),
                    $calc('Passing 40 mm', 'P40', '%', '100 - CR40', '100 - cumulative retained', $atLeast(100)),
                    $calc('Passing 20 mm', 'P20', '%', '100 - CR20', '100 - cumulative retained', $range(95, 100)),
                    $calc('Passing 10 mm', 'P10', '%', '100 - CR10', '100 - cumulative retained', $range(25, 55)),
                    $calc('Passing 4.75 mm', 'P475', '%', '100 - CR475', '100 - cumulative retained', $range(0, 10)),
                ]
            ),

            'CA_SPECIFIC_GRAVITY' => $preset(
                'Coarse Aggregate Specific Gravity (Wire Basket)', 'SPECIFIC_GRAVITY', 'IS 2386 (Part 3)', 'ratio',
                'Specific gravity and water absorption of coarse aggregate by the wire-basket method. Typically 2.6–2.9; IS 383 sets no limit, so no pass/fail rule is applied.',
                $specificGravity('Aggregate', true)
            ),

            'CA_WATER_ABSORPTION' => $preset(
                'Coarse Aggregate Water Absorption', 'WATER_ABSORPTION', 'IS 2386 (Part 3)', '%',
                'Water absorption of coarse aggregate: (SSD - oven-dry) / oven-dry × 100. Used for mix water correction; no pass/fail rule.',
                $waterAbsorption()
            ),

            'CA_FLAKINESS_INDEX' => $preset(
                'Coarse Aggregate Flakiness Index', 'FLAKINESS_INDEX', 'IS 2386 (Part 1)', '%',
                'Weight passing the thickness gauge as a percentage of the sample tested. IS 383 limits flakiness and elongation combined (see the Elongation Index preset), so this test has no rule of its own.',
                [
                    $in('Total Sample Weight Tested', 'TOTAL_WT', 'g'),
                    $in('Weight Passing Thickness Gauge', 'FLAKY_WT', 'g'),
                    $calc('Flakiness Index', 'FI', '%', 'FLAKY_WT / TOTAL_WT * 100', 'Flaky weight / total × 100'),
                ]
            ),

            'CA_ELONGATION_INDEX' => $preset(
                'Coarse Aggregate Elongation Index', 'ELONGATION_INDEX', 'IS 2386 (Part 1) / IS 383', '%',
                'Weight retained on the length gauge as a percentage of the non-flaky sample. Enter the Flakiness Index of the same sample to get the combined index, limited to 40% by IS 383.',
                [
                    $in('Non-Flaky Sample Weight Tested', 'NONFLAKY_WT', 'g'),
                    $in('Weight Retained on Length Gauge', 'ELONG_WT', 'g'),
                    $in('Flakiness Index of Same Sample', 'FI', '%'),
                    $calc('Elongation Index', 'EI', '%', 'ELONG_WT / NONFLAKY_WT * 100', 'Elongated weight / non-flaky weight × 100'),
                    $calc('Combined Flakiness + Elongation Index', 'FI_EI', '%', 'FI + EI', 'FI + EI', $atMost(40)),
                ]
            ),

            'CA_AIV' => $preset(
                'Aggregate Impact Value', 'AIV', 'IS 2386 (Part 4) / IS 383', '%',
                'Fines passing 2.36 mm after 15 blows as a percentage of the sample. Limit is 45% for concrete other than wearing surfaces per IS 383; use 30% for wearing surfaces.',
                [
                    $in('Oven-Dry Sample Weight (W1)', 'W1_WT', 'g'),
                    $in('Weight Passing 2.36 mm (W2)', 'W2_WT', 'g'),
                    $calc('Aggregate Impact Value', 'AIV', '%', 'W2_WT / W1_WT * 100', 'W2 / W1 × 100', $atMost(45)),
                ]
            ),

            'CA_ACV' => $preset(
                'Aggregate Crushing Value', 'ACV', 'IS 2386 (Part 4) / IS 383', '%',
                'Fines passing 2.36 mm after 400 kN loading as a percentage of the sample. Limit is 45% for concrete other than wearing surfaces per IS 383; use 30% for wearing surfaces.',
                [
                    $in('Oven-Dry Sample Weight (A)', 'A_WT', 'g'),
                    $in('Weight Passing 2.36 mm (B)', 'B_WT', 'g'),
                    $calc('Aggregate Crushing Value', 'ACV', '%', 'B_WT / A_WT * 100', 'B / A × 100', $atMost(45)),
                ]
            ),

            // ── MIXING WATER (IS 456 cl. 5.4) ─────────────────────────────────────
            'WATER_PH' => $preset(
                'Water pH', 'PH', 'IS 3025 (Part 11) / IS 456', 'pH',
                'pH of mixing water by pH meter. IS 456 requires pH not less than 6.',
                [
                    $in('Water Temperature', 'TEMP_C', '°C', ['is_required' => false]),
                    $in('pH Reading', 'PH', 'pH', $atLeast(6)),
                ]
            ),

            'WATER_CHLORIDE' => $preset(
                'Water Chloride Content', 'CHLORIDE', 'IS 3025 (Part 32) / IS 456', 'mg/l',
                'Chloride (as Cl) by silver nitrate titration: (A - B) × N × 35450 / V. IS 456 limit is 500 mg/l for reinforced concrete; use 2000 mg/l for plain concrete.',
                [
                    $in('Sample Volume (V)', 'SAMPLE_ML', 'ml', ['default_value' => '100']),
                    $in('AgNO₃ Normality (N)', 'AGNO3_N', 'N', ['default_value' => '0.0141']),
                    $in('Titre for Sample (A)', 'TITRE_ML', 'ml'),
                    $in('Titre for Blank (B)', 'BLANK_ML', 'ml', ['default_value' => '0']),
                    $calc('Chloride as Cl', 'CL_MGL', 'mg/l', '(TITRE_ML - BLANK_ML) * AGNO3_N * 35450 / SAMPLE_ML', '(A - B) × N × 35450 / V', $atMost(500)),
                ]
            ),

            'WATER_SULPHATE' => $preset(
                'Water Sulphate Content', 'SULPHATE', 'IS 3025 (Part 24) / IS 456', 'mg/l',
                'Sulphate by gravimetric barium sulphate method. SO₃ = BaSO₄ (mg) × 343 / V; SO₄ = BaSO₄ (mg) × 411.6 / V. IS 456 limit is 400 mg/l as SO₃.',
                [
                    $in('Sample Volume (V)', 'SAMPLE_ML', 'ml', ['default_value' => '100']),
                    $in('BaSO₄ Precipitate Weight', 'BASO4_MG', 'mg'),
                    $calc('Sulphate as SO₄', 'SO4_MGL', 'mg/l', 'BASO4_MG * 411.6 / SAMPLE_ML', 'BaSO₄ × 411.6 / V'),
                    $calc('Sulphate as SO₃', 'SO3_MGL', 'mg/l', 'BASO4_MG * 343 / SAMPLE_ML', 'BaSO₄ × 343 / V', $atMost(400)),
                ]
            ),

            'WATER_TDS' => $preset(
                'Water Total Dissolved Solids', 'TDS', 'IS 3025 (Part 16, 18) / IS 456', 'mg/l',
                'Filtered sample evaporated at 180 °C (total dissolved solids), then ignited at 550 °C. The residue left after ignition is the inorganic part, limited to 3000 mg/l by IS 456; the loss on ignition is organic (see the Organic Impurities preset).',
                [
                    $in('Filtered Sample Volume', 'SAMPLE_ML', 'ml', ['default_value' => '100']),
                    $in('Empty Dish Weight', 'DISH_WT', 'g'),
                    $in('Dish + Residue After 180 °C', 'DRIED_WT', 'g'),
                    $in('Dish + Residue After 550 °C Ignition', 'IGNITED_WT', 'g'),
                    $calc('Total Dissolved Solids', 'TDS_MGL', 'mg/l', "(DRIED_WT - DISH_WT) {$mgPerLitre}", '(Dried - Dish) × 10⁶ / V'),
                    $calc('Inorganic (Fixed) Solids', 'INORGANIC_MGL', 'mg/l', "(IGNITED_WT - DISH_WT) {$mgPerLitre}", '(Ignited - Dish) × 10⁶ / V', $atMost(3000)),
                ]
            ),

            'WATER_ORGANIC_IMPURITIES' => $preset(
                'Water Organic Impurities', 'ORGANIC_IMPURITIES', 'IS 3025 (Part 18) / IS 456', 'mg/l',
                'Organic (volatile) solids as loss on ignition at 550 °C of the residue dried at 180 °C. IS 456 limit is 200 mg/l.',
                [
                    $in('Filtered Sample Volume', 'SAMPLE_ML', 'ml', ['default_value' => '100']),
                    $in('Dish + Residue After 180 °C', 'DRIED_WT', 'g'),
                    $in('Dish + Residue After 550 °C Ignition', 'IGNITED_WT', 'g'),
                    $calc('Organic Solids', 'ORGANIC_MGL', 'mg/l', "(DRIED_WT - IGNITED_WT) {$mgPerLitre}", '(Dried - Ignited) × 10⁶ / V', $atMost(200)),
                ]
            ),

            // ── ADMIXTURE (IS 9103 uniformity) ────────────────────────────────────
            'ADMIX_SPECIFIC_GRAVITY' => $preset(
                'Admixture Specific Gravity (Relative Density)', 'SPECIFIC_GRAVITY', 'IS 9103', 'ratio',
                'Relative density by density bottle: (W2 - W1) / (W3 - W1). IS 9103 uniformity requires it within ±0.02 of the manufacturer\'s stated value.',
                [
                    $in('Empty Bottle (W1)', 'W1_WT', 'g'),
                    $in('Bottle + Admixture (W2)', 'W2_WT', 'g'),
                    $in('Bottle + Water (W3)', 'W3_WT', 'g'),
                    $in('Manufacturer Stated Value', 'STATED_SG', 'ratio'),
                    $calc('Relative Density', 'SG', 'ratio', '(W2_WT - W1_WT) / (W3_WT - W1_WT)', '(W2 - W1) / (W3 - W1)'),
                    $calc('Deviation from Stated Value', 'SG_DEV', 'ratio', 'SG - STATED_SG', 'Measured - stated', $range(-0.02, 0.02)),
                ]
            ),

            'ADMIX_PH' => $preset(
                'Admixture pH', 'PH', 'IS 9103 / ASTM C494', 'pH',
                'pH of the admixture as supplied. Uniformity: within ±1.0 of the manufacturer\'s stated value.',
                [
                    $in('pH Reading', 'PH', 'pH'),
                    $in('Manufacturer Stated pH', 'STATED_PH', 'pH'),
                    $calc('Deviation from Stated pH', 'PH_DEV', 'pH', 'PH - STATED_PH', 'Measured - stated', $range(-1, 1)),
                ]
            ),

            'ADMIX_SOLID_CONTENT' => $preset(
                'Admixture Solid (Dry Material) Content', 'SOLID_CONTENT', 'IS 9103', '%',
                'Residue after oven drying at 105 °C as a percentage of the sample. IS 9103 uniformity requires it within ±5% (relative) of the manufacturer\'s stated value.',
                [
                    $in('Empty Dish (W1)', 'W1_WT', 'g'),
                    $in('Dish + Admixture (W2)', 'W2_WT', 'g'),
                    $in('Dish + Residue After Drying (W3)', 'W3_WT', 'g'),
                    $in('Manufacturer Stated Solid Content', 'STATED_PCT', '%'),
                    $calc('Solid Content', 'SOLIDS_PCT', '%', '(W3_WT - W1_WT) / (W2_WT - W1_WT) * 100', '(W3 - W1) / (W2 - W1) × 100'),
                    $calc('Deviation from Stated Value', 'SOLIDS_DEV', '%', '(SOLIDS_PCT - STATED_PCT) / STATED_PCT * 100', '(Measured - stated) / stated × 100', $range(-5, 5)),
                ]
            ),

            'ADMIX_SLUMP_RETENTION' => $preset(
                'Cement Compatibility (Slump Retention)', 'SLUMP_RETENTION', 'Project specification', '%',
                'Compare control and admixture trials at the same observation time.',
                [
                    $in('Cement lot', 'CEMENT_LOT', '', ['data_type' => 'text']),
                    $in('Admixture dosage by cement mass', 'DOSAGE', '%'),
                    $in('Elapsed observation time', 'ELAPSED', 'min'),
                    $in('Control initial slump', 'CONTROL_INITIAL', 'mm'),
                    $in('Control final slump', 'CONTROL_FINAL', 'mm'),
                    $in('Trial initial slump', 'INITIAL', 'mm'),
                    $in('Trial final slump', 'FINAL', 'mm'),
                    $calc('Slump loss', 'LOSS', 'mm', 'INITIAL - FINAL', 'Initial minus final slump'),
                    $calc('Slump retention', 'RETENTION', '%', '100 * FINAL / INITIAL', 'Final / initial × 100'),
                    $in('Trial observations', 'OBSERVATIONS', '', ['data_type' => 'text']),
                ]
            ),

            'ADMIX_CEMENT_COMPATIBILITY' => $preset(
                'Admixture Compatibility with Cement', 'CEMENT_COMPATIBILITY', 'IS 9103 / IS 4031 (Part 5)', 'min',
                'Setting times of cement paste with and without the admixture at the intended dosage (Vicat). Reports the change in initial and final setting time. Acceptable change depends on the admixture type (IS 9103 Table 1), so set the limits for the admixture in use.',
                [
                    $in('Admixture Dosage', 'DOSAGE_PCT', '% by cement wt'),
                    $in('Control Initial Setting Time', 'CTRL_IST', 'min', ['data_type' => 'integer']),
                    $in('Control Final Setting Time', 'CTRL_FST', 'min', ['data_type' => 'integer']),
                    $in('Initial Setting Time with Admixture', 'ADMIX_IST', 'min', ['data_type' => 'integer']),
                    $in('Final Setting Time with Admixture', 'ADMIX_FST', 'min', ['data_type' => 'integer']),
                    $calc('Change in Initial Setting Time', 'IST_DEV', 'min', 'ADMIX_IST - CTRL_IST', 'With admixture - control'),
                    $calc('Change in Final Setting Time', 'FST_DEV', 'min', 'ADMIX_FST - CTRL_FST', 'With admixture - control'),
                ]
            ),
        ];
    }
}
