<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:35 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * Rebound number quality band (informative; it never passes or fails the test on its own).
 */
class ReboundCalculator implements HardenedCalculator
{
    public function interpret(QcTest $test, array $values): array
    {
        $average = HardenedCalculators::mean($values['R'] ?? []);
        if ($average === null) {
            return [];
        }
        $band = collect(config('qc_hardened.rebound_grading'))->sortByDesc('min')->first(fn ($b) =>
            !empty($b['exclusive']) ? $average > $b['min'] : $average >= $b['min']);

        return [
            'AVG_R' => [
                'status' => 'NONE',
                'text' => sprintf('%.1f average rebound — %s', $average, $band['quality'] ?? 'Unknown'),
                'criteria' => ['standard_reference' => 'IS 13311 Part 2', 'grading' => config('qc_hardened.rebound_grading')],
            ],
        ];
    }
}
