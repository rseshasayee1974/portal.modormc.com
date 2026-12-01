<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:47:44 Asia/Calcutta (UTC+05:30)
*/

/*
|--------------------------------------------------------------------------
| Hardened concrete testing rules
|--------------------------------------------------------------------------
|
| Default limits used by the hardened concrete testing process. These values
| are copied into each evaluation's criteria_snapshot, so changing them only
| affects future evaluations.
|
| Verify every limit against the IS 456 / IS 516 / IS 13311 editions and
| amendments your plants follow before relying on them for acceptance.
|
*/

return [

    // IS 456 cl 15.2.2 - minimum samples per pour quantity (m3) for one grade on one day.
    'sampling_frequency' => [
        ['max_m3' => 5, 'samples' => 1],
        ['max_m3' => 15, 'samples' => 2],
        ['max_m3' => 30, 'samples' => 3],
        ['max_m3' => 50, 'samples' => 4],
        // Above the last band: one more sample for each additional block (or part) of this many m3.
        'additional_per_m3' => 50,
    ],

    // Specimen identity: CB-{yymmdd}-{test id}-{nominal age}D-{n}
    'specimen_code_prefix' => 'CB',

    // Demoulding window after casting (hours).
    'demould_window_hours' => ['min' => 16, 'max' => 24, 'alert_after' => 48],

    // Curing tank water temperature (deg C) when the tank itself has no limits set.
    'curing_temperature_c' => ['min' => 25.0, 'max' => 29.0],

    // Permitted testing window around the nominal age, in hours.
    'age_tolerance_hours' => [
        1 => 0.5,
        3 => 2,
        7 => 2,
        28 => 12,
        56 => 24,
        90 => 48,
    ],

    // Age at which conformity (IS 456 Table 11) is evaluated.
    'acceptance_age_days' => 28,

    'conformity' => [
        'group_size' => 4,
        // Results needed before the established SD replaces the assumed SD.
        'established_sd_min_results' => 30,
        'sd_multiplier' => 0.825,
        // Ordered by max_fck; the first matching band applies.
        'bands' => [
            ['max_fck' => 15, 'mean_margin' => 3.0, 'individual_margin' => 3.0],
            ['max_fck' => null, 'mean_margin' => 4.0, 'individual_margin' => 4.0],
        ],
        // A specimen differing from the set average by more than this fraction invalidates the set.
        'specimen_variation_limit' => 0.15,
        'min_valid_specimens' => 2,
    ],

    // Assumed SD (N/mm2) by grade when the grade master has none (IS 456 Table 8 / IS 10262).
    'assumed_sd' => [
        ['max_fck' => 15, 'sd' => 3.5],
        ['max_fck' => 25, 'sd' => 4.0],
        ['max_fck' => null, 'sd' => 5.0],
    ],

    // IS 456 cl 17.4.3 - core test acceptance, as fractions of fck (cube-equivalent strength).
    'core_acceptance' => ['average_min_ratio' => 0.85, 'individual_min_ratio' => 0.75],

    // Ultrasonic pulse velocity quality grading (km/s), lowest limit first match from the top.
    'upv_grading' => [
        ['min_kms' => 4.4, 'grade' => 'Excellent'],
        ['min_kms' => 3.75, 'grade' => 'Good'],
        ['min_kms' => 3.0, 'grade' => 'Doubtful'],
        ['min_kms' => 0, 'grade' => 'Poor'],
    ],

    // Below this average pulse velocity (km/s) a UPV test fails.
    'upv_min_acceptable_kms' => 3.75,

    // Rebound hammer quality bands by average rebound number (IS 13311 Part 2).
    'rebound_grading' => [
        ['min' => 40, 'exclusive' => true, 'quality' => 'Very good hard layer'],
        ['min' => 30, 'quality' => 'Good layer'],
        ['min' => 20, 'quality' => 'Fair'],
        ['min' => 0.000001, 'quality' => 'Poor concrete'],
        ['min' => 0, 'quality' => 'Delaminated'],
    ],

    // Flexural test (IS 516 Part 1): beams breaking closer than this to a support (by beam depth, mm) are discarded.
    'flexural_min_fracture_distance_mm' => [150 => 170, 100 => 110],
    // Flexural acceptance: mean of valid beams >= factor x sqrt(fck) (IS 456 cl 6.2.2).
    'flexural_factor' => 0.7,

    // RCPT (ASTM C1202) chloride ion penetrability by charge passed (coulombs).
    'rcpt_grading' => [
        ['max_coulombs' => 100, 'grade' => 'Negligible'],
        ['max_coulombs' => 1000, 'grade' => 'Very Low'],
        ['max_coulombs' => 2000, 'grade' => 'Low'],
        ['max_coulombs' => 4000, 'grade' => 'Moderate'],
        ['max_coulombs' => null, 'grade' => 'High'],
    ],

    'permeability_max_depth_mm' => 25.0,
    'rcpt_max_charge_c' => 2000.0,

    'failure_patterns' => [
        'satisfactory' => 'Satisfactory (explosive / pyramidal)',
        'unsatisfactory_cone' => 'Unsatisfactory - cone and split',
        'unsatisfactory_shear' => 'Unsatisfactory - shear',
        'unsatisfactory_columnar' => 'Unsatisfactory - columnar',
        'unsatisfactory_tension' => 'Unsatisfactory - tension',
    ],

    'test_families' => [
        'cube_compressive' => 'Cube compressive strength',
        'cylinder_compressive' => 'Cylinder compressive strength',
        'flexural' => 'Flexural strength',
        'split_tensile' => 'Split tensile strength',
        'core' => 'Core compressive strength',
        'rebound' => 'Rebound hammer',
        'upv' => 'Ultrasonic pulse velocity',
        'water_permeability' => 'Water permeability',
        'rcpt' => 'Rapid chloride permeability',
    ],

    // A pending set this many days past its due date raises an "overdue" NCR.
    'overdue_ncr_after_days' => 2,
    // Ignore sets due longer ago than this, so history does not flood the NCR register.
    'overdue_ncr_lookback_days' => 30,

    // Fresh concrete acceptance at sampling (IS 1199 methods; limits per your RMC / project specification).
    'fresh_concrete' => [
        // Measured slump may differ from the specified slump by at most this many mm (checked only when specified).
        'slump_tolerance_mm' => 25,
        // Maximum concrete temperature at delivery / placing.
        'max_concrete_temp_c' => 35,
        // Wet density range for normal-weight concrete.
        'density_kg_m3' => ['min' => 2300, 'max' => 2550],
        // Air content: maximum for non air-entrained concrete, range for air-entrained concrete.
        'max_air_pct' => 3.0,
        'air_entrained_pct' => ['min' => 4.0, 'max' => 7.0],
    ],

    // Days before calibration expiry to start reminding.
    'calibration_reminder_days' => 15,
];
