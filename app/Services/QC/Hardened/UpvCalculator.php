<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:35 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * Pulse velocity quality grade; below the acceptable band the test fails.
 */
class UpvCalculator implements HardenedCalculator
{
    public function interpret(QcTest $test, array $values): array
    {
        $velocity = HardenedCalculators::mean($values['AVG_V'] ?? $values['V_KMS'] ?? []);
        if ($velocity === null) {
            return [];
        }
        $grade = collect(config('qc_hardened.upv_grading'))->sortByDesc('min_kms')->first(fn ($b) => $velocity + 1e-9 >= (float) $b['min_kms']);
        $minimum = (float) config('qc_hardened.upv_min_acceptable_kms', 3.75);
        $pass = $velocity + 1e-9 >= $minimum;

        return [
            'AVG_V' => [
                'status' => $pass ? 'PASS' : 'FAIL',
                'text' => sprintf('%.2f km/s — %s concrete quality', $velocity, $grade['grade'] ?? 'Unknown'),
                'criteria' => ['standard_reference' => 'IS 516 Part 5 Sec 1', 'grading' => config('qc_hardened.upv_grading'), 'min_acceptable_kms' => $minimum],
            ],
        ];
    }
}
