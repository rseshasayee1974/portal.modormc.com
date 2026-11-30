<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:35 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * Discards beams that broke too close to a support and checks the mean of valid beams
 * against 0.7·√fck (IS 456 cl 6.2.2).
 */
class FlexuralCalculator implements HardenedCalculator
{
    public function interpret(QcTest $test, array $values): array
    {
        $strengths = $values['FB_MPA'] ?? [];
        $distances = $values['A_MM'] ?? [];
        if (!$strengths) {
            return [];
        }
        $depth = (float) (($values['D_MM'] ?? [150])[0] ?? 150);
        $minDistance = (float) (config('qc_hardened.flexural_min_fracture_distance_mm')[(int) round($depth)] ?? round($depth * 170 / 150));

        $valid = [];
        $discarded = 0;
        foreach ($strengths as $i => $strength) {
            $a = $distances[$i] ?? null;
            if ($a !== null && $a + 1e-9 < $minDistance) {
                $discarded++;
                continue;
            }
            $valid[] = $strength;
        }

        $fck = HardenedCalculators::fck($test);
        if (!$valid) {
            return ['AVG_FB' => ['status' => 'FAIL', 'text' => "All beams broke closer than {$minDistance} mm to a support and are discarded; retest required."]];
        }
        $average = HardenedCalculators::mean($valid);
        $note = $discarded ? " ({$discarded} beam(s) discarded: fracture within {$minDistance} mm of a support)" : '';
        if ($fck === null) {
            return ['AVG_FB' => ['status' => 'NONE', 'text' => sprintf('%.2f MPa from %d valid beam(s)%s; set the grade fck to check 0.7·√fck.', $average, count($valid), $note)]];
        }

        $required = round((float) config('qc_hardened.flexural_factor', 0.7) * sqrt($fck), 2);
        $pass = $average + 1e-9 >= $required;

        return [
            'AVG_FB' => [
                'status' => $pass ? 'PASS' : 'FAIL',
                'text' => sprintf('%.2f MPa from %d valid beam(s)%s; required ≥ %.2f MPa (0.7·√fck)', $average, count($valid), $note, $required),
                'criteria' => [
                    'standard_reference' => 'IS 516 Part 1 / IS 456 cl 6.2.2', 'fck_mpa' => $fck,
                    'required_mpa' => $required, 'min_fracture_distance_mm' => $minDistance,
                    'valid_beams' => count($valid), 'discarded_beams' => $discarded, 'valid_average_mpa' => round($average, 2),
                ],
            ],
        ];
    }
}
