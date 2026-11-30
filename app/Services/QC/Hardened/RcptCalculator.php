<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:35 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * ASTM C1202 chloride ion penetrability band; the pass/fail limit stays on the parameter rule.
 */
class RcptCalculator implements HardenedCalculator
{
    public function interpret(QcTest $test, array $values): array
    {
        $charge = HardenedCalculators::mean($values['AVG_CHARGE'] ?? $values['CHARGE_C'] ?? []);
        if ($charge === null) {
            return [];
        }
        $band = collect(config('qc_hardened.rcpt_grading'))->first(fn ($b) => $b['max_coulombs'] === null || $charge <= (float) $b['max_coulombs']);

        return [
            'AVG_CHARGE' => [
                'text' => sprintf('%.0f C — %s chloride ion penetrability', $charge, $band['grade'] ?? 'Unknown'),
            ],
        ];
    }
}
