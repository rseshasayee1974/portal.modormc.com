<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:35 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * IS 456 cl 17.4.3: average equivalent cube strength ≥ 0.85·fck and every core ≥ 0.75·fck.
 */
class CoreCalculator implements HardenedCalculator
{
    public function interpret(QcTest $test, array $values): array
    {
        $cores = $values['FC_CUBE'] ?? [];
        $fck = HardenedCalculators::fck($test);
        if (!$cores) {
            return [];
        }
        if ($fck === null) {
            return ['AVG_FC_CUBE' => ['status' => 'NONE', 'text' => 'Set the grade fck to evaluate core acceptance (IS 456 cl 17.4.3).']];
        }

        $limits = config('qc_hardened.core_acceptance');
        $avgMin = round($fck * (float) $limits['average_min_ratio'], 2);
        $eachMin = round($fck * (float) $limits['individual_min_ratio'], 2);
        $average = HardenedCalculators::mean($cores);
        $lowest = min($cores);
        $pass = $average + 1e-9 >= $avgMin && $lowest + 1e-9 >= $eachMin;

        return [
            'AVG_FC_CUBE' => [
                'status' => $pass ? 'PASS' : 'FAIL',
                'text' => sprintf('%.2f MPa average (≥ %.2f) · lowest core %.2f MPa (≥ %.2f) — %s',
                    $average, $avgMin, $lowest, $eachMin, $pass ? 'acceptable' : 'not acceptable'),
                'criteria' => [
                    'standard_reference' => 'IS 456 cl 17.4.3', 'fck_mpa' => $fck,
                    'average_min_mpa' => $avgMin, 'individual_min_mpa' => $eachMin,
                    'average_min_ratio' => (float) $limits['average_min_ratio'], 'individual_min_ratio' => (float) $limits['individual_min_ratio'],
                ],
            ],
        ];
    }
}
