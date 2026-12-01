<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:10:54 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTestParameter;

/**
 * Test-type presets for hardened concrete tests other than the cube test.
 *
 * Formulas use the existing FormulaEngine. Its min()/max() only accept plain numbers, so
 * expressions inside them are first computed as helper parameters (e.g. A3_MM, CORR_RAW).
 * Grade-dependent acceptance (core, flexural) and quality grades (UPV, rebound, RCPT) are
 * applied afterwards by the calculators in this namespace.
 *
 * Verify every constant against the standard editions your plants follow before relying on it.
 */
class HardenedTestPresets
{
    public static function all(): array
    {
        $p = fn (string $name, string $code, string $unit, string $scope, array $extra = []) => array_merge([
            'name' => $name, 'code' => $code, 'data_type' => 'decimal', 'unit' => $unit, 'scope' => $scope,
            'is_required' => empty($extra['is_calculated']), 'is_calculated' => false,
        ], $extra);
        $calc = fn (string $name, string $code, string $unit, string $scope, string $formula, string $expression, array $extra = []) =>
            $p($name, $code, $unit, $scope, array_merge([
                'is_required' => false, 'is_calculated' => true, 'is_summary' => $scope === 'summary',
                'formula' => $formula, 'formula_expression' => $expression,
            ], $extra));

        $presets = [
            'HARDENED_FLEXURAL' => [
                'code' => 'FLEXURAL_IS516',
                'name' => 'Flexural Strength of Concrete (Beam)',
                'test_family' => 'flexural',
                'standard' => 'IS 516 (Part 1/Sec 1)',
                'unit' => 'MPa',
                'specimen_count' => 3,
                'specimen_shape' => 'Beam',
                'specimen_dimensions' => '150x150x700 mm',
                'description' => 'Modulus of rupture by third-point loading. fb = P·l/(b·d²) when the fracture is within the middle third (a > l/3), else 3·P·a/(b·d²); beams with a below the permitted minimum are discarded. Acceptance: mean of valid beams ≥ 0.7·√fck (IS 456 cl 6.2.2).',
                'parameters' => [
                    $p('Beam Width b', 'B_MM', 'mm', 'test', ['default_value' => '150']),
                    $p('Beam Depth d', 'D_MM', 'mm', 'test', ['default_value' => '150']),
                    $p('Supported Span l', 'L_MM', 'mm', 'test', ['default_value' => '600']),
                    $p('Fracture Distance a (from nearer support)', 'A_MM', 'mm', 'specimen'),
                    $p('Maximum Load P', 'P_KN', 'kN', 'specimen'),
                    $calc('Three Times a', 'A3_MM', 'mm', 'specimen', '3 * A_MM', '3 × a'),
                    $calc('Flexural Strength fb', 'FB_MPA', 'MPa', 'specimen', 'P_KN * 1000 * min(L_MM, A3_MM) / (B_MM * D_MM * D_MM)', 'P × min(l, 3a) / (b × d²)'),
                    $calc('Average Flexural Strength', 'AVG_FB', 'MPa', 'summary', 'AVG(FB_MPA)', 'Average of beams'),
                ],
            ],

            'HARDENED_SPLIT_TENSILE' => [
                'code' => 'SPLIT_TENSILE_IS5816',
                'name' => 'Splitting Tensile Strength (Cylinder)',
                'test_family' => 'split_tensile',
                'standard' => 'IS 5816',
                'unit' => 'MPa',
                'specimen_count' => 3,
                'specimen_shape' => 'Cylinder',
                'specimen_dimensions' => '150 dia x 300 mm',
                'description' => 'Splitting tensile strength fct = 2P / (π·l·d).',
                'parameters' => [
                    $p('Cylinder Length l', 'L_MM', 'mm', 'test', ['default_value' => '300']),
                    $p('Cylinder Diameter d', 'D_MM', 'mm', 'test', ['default_value' => '150']),
                    $p('Maximum Load P', 'P_KN', 'kN', 'specimen'),
                    $calc('Splitting Tensile Strength', 'FCT_MPA', 'MPa', 'specimen', '2 * P_KN * 1000 / (3.14159265 * L_MM * D_MM)', '2P / (π × l × d)'),
                    $calc('Average Splitting Tensile Strength', 'AVG_FCT', 'MPa', 'summary', 'AVG(FCT_MPA)', 'Average of cylinders'),
                ],
            ],

            'HARDENED_CORE' => [
                'code' => 'CORE_IS516_P4',
                'name' => 'Core Compressive Strength',
                'test_family' => 'core',
                'standard' => 'IS 516 (Part 4) / IS 456 cl 17.4',
                'unit' => 'MPa',
                'specimen_count' => 3,
                'specimen_shape' => 'Core',
                'specimen_dimensions' => null,
                'description' => 'Drilled cores. Strength corrected for L/D (factor 0.11·L/D + 0.78, at most 1.0) and converted to equivalent cube strength (× 1.25). Acceptance (IS 456 cl 17.4.3): average ≥ 0.85·fck and each core ≥ 0.75·fck.',
                'parameters' => [
                    $p('Core Diameter', 'D_MM', 'mm', 'specimen'),
                    $p('Core Length (capped)', 'L_MM', 'mm', 'specimen'),
                    $p('Maximum Load', 'P_KN', 'kN', 'specimen'),
                    $calc('L/D Ratio', 'LD', '', 'specimen', 'L_MM / D_MM', 'Length / Diameter'),
                    $calc('L/D Factor (uncapped)', 'CORR_RAW', '', 'specimen', '0.11 * LD + 0.78', '0.11 × L/D + 0.78'),
                    $calc('L/D Correction Factor', 'CORR', '', 'specimen', 'min(1, CORR_RAW)', 'min(1, factor)'),
                    $calc('Core Strength (as tested)', 'FC_CYL', 'MPa', 'specimen', 'P_KN * 1000 / (0.785398163 * D_MM * D_MM)', 'P / (π d² / 4)'),
                    $calc('Equivalent Cube Strength', 'FC_CUBE', 'MPa', 'specimen', 'FC_CYL * CORR * 1.25', 'Core strength × correction × 1.25'),
                    $calc('Average Equivalent Cube Strength', 'AVG_FC_CUBE', 'MPa', 'summary', 'AVG(FC_CUBE)', 'Average of cores'),
                ],
            ],

            'HARDENED_REBOUND' => [
                'code' => 'REBOUND_IS516_P5',
                'name' => 'Rebound Hammer Test',
                'test_family' => 'rebound',
                'standard' => 'IS 516 (Part 5/Sec 4) / IS 13311 (Part 2)',
                'unit' => '',
                'specimen_count' => 10,
                'specimen_shape' => 'In-situ',
                'specimen_dimensions' => null,
                'description' => 'At least 10 readings per test location. Estimated strength uses the plant\'s own correlation (slope and intercept) when entered; the quality band is reported from the average rebound number.',
                'parameters' => [
                    $p('Correlation Slope (optional)', 'CURVE_SLOPE', '', 'test', ['is_required' => false]),
                    $p('Correlation Intercept (optional)', 'CURVE_INTERCEPT', 'MPa', 'test', ['is_required' => false]),
                    $p('Rebound Number', 'R', '', 'specimen'),
                    $calc('Average Rebound Number', 'AVG_R', '', 'summary', 'AVG(R)', 'Average of readings'),
                    $calc('Estimated Strength', 'EST_MPA', 'MPa', 'summary', 'CURVE_SLOPE * AVG(R) + CURVE_INTERCEPT', 'Slope × average rebound + intercept'),
                ],
            ],

            'HARDENED_UPV' => [
                'code' => 'UPV_IS516_P5',
                'name' => 'Ultrasonic Pulse Velocity Test',
                'test_family' => 'upv',
                'standard' => 'IS 516 (Part 5/Sec 1) / IS 13311 (Part 1)',
                'unit' => 'km/s',
                'specimen_count' => 3,
                'specimen_shape' => 'In-situ',
                'specimen_dimensions' => null,
                'description' => 'Pulse velocity V = path length / transit time (mm/µs = km/s), graded Excellent / Good / Doubtful / Poor.',
                'parameters' => [
                    $p('Path Length', 'PATH_MM', 'mm', 'specimen'),
                    $p('Transit Time', 'T_US', 'µs', 'specimen'),
                    $calc('Pulse Velocity', 'V_KMS', 'km/s', 'specimen', 'PATH_MM / T_US', 'Path length / transit time'),
                    $calc('Average Pulse Velocity', 'AVG_V', 'km/s', 'summary', 'AVG(V_KMS)', 'Average of paths'),
                ],
            ],

            'HARDENED_WATER_PERMEABILITY' => [
                'code' => 'WATER_PERM_EN12390_8',
                'name' => 'Water Permeability (Depth of Penetration)',
                'test_family' => 'water_permeability',
                'standard' => 'EN 12390-8 / DIN 1048',
                'unit' => 'mm',
                'specimen_count' => 3,
                'specimen_shape' => 'Cube',
                'specimen_dimensions' => '150x150x150 mm',
                'description' => 'Maximum depth of water penetration under pressure. Default limit 25 mm average — set the project specification.',
                'parameters' => [
                    $p('Maximum Depth of Penetration', 'DEPTH_MM', 'mm', 'specimen'),
                    $calc('Average Depth of Penetration', 'AVG_DEPTH', 'mm', 'summary', 'AVG(DEPTH_MM)', 'Average of specimens', [
                        'rule_type' => QcTestParameter::RULE_TYPE_LESS_THAN_OR_EQUAL, 'max_value' => config('qc_hardened.permeability_max_depth_mm'),
                    ]),
                ],
            ],

            'HARDENED_RCPT' => [
                'code' => 'RCPT_ASTM_C1202',
                'name' => 'Rapid Chloride Penetration Test (RCPT)',
                'test_family' => 'rcpt',
                'standard' => 'ASTM C1202',
                'unit' => 'C',
                'specimen_count' => 2,
                'specimen_shape' => 'Disc',
                'specimen_dimensions' => '100 dia x 50 mm',
                'description' => 'Total charge passed in 6 hours, graded Negligible / Very Low / Low / Moderate / High. Default limit 2000 coulombs average — set the project specification.',
                'parameters' => [
                    $p('Charge Passed', 'CHARGE_C', 'C', 'specimen'),
                    $calc('Average Charge Passed', 'AVG_CHARGE', 'C', 'summary', 'AVG(CHARGE_C)', 'Average of specimens', [
                        'rule_type' => QcTestParameter::RULE_TYPE_LESS_THAN_OR_EQUAL, 'max_value' => config('qc_hardened.rcpt_max_charge_c'),
                    ]),
                ],
            ],
        ];

        foreach ($presets as &$preset) {
            $preset += ['category' => 'Concrete', 'qc_test_type' => strtoupper($preset['test_family'])];
            foreach ($preset['parameters'] as $i => &$parameter) {
                $parameter['display_order'] = $i + 1;
            }
        }

        return $presets;
    }
}
