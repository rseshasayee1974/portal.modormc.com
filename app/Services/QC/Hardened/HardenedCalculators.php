<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:35 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * Calculators for the hardened test families. Limits come from config/qc_hardened.php so they
 * are reviewed in one place and copied into each result's criteria snapshot.
 */
final class HardenedCalculators
{
    /**
     * @return array<string, class-string<HardenedCalculator>>
     */
    public static function map(): array
    {
        return [
            'core' => CoreCalculator::class,
            'flexural' => FlexuralCalculator::class,
            'upv' => UpvCalculator::class,
            'rebound' => ReboundCalculator::class,
            'rcpt' => RcptCalculator::class,
        ];
    }

    public static function fck(QcTest $test): ?float
    {
        $fck = $test->sample?->concreteGrade?->characteristic_strength_mpa;

        return $fck !== null && (float) $fck > 0 ? (float) $fck : null;
    }

    public static function mean(array $values): ?float
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null));

        return $values ? array_sum($values) / count($values) : null;
    }
}
