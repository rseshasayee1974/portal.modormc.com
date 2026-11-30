<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:27 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;

/**
 * Post-processes the generic formula results of one hardened test family where a static
 * parameter rule is not enough (grade-dependent limits, quality bands, invalid specimens).
 */
interface HardenedCalculator
{
    /**
     * @param  array<string, list<float>>  $values  Parameter code => values (one per row; summaries have one value)
     * @return array<string, array{status?: string, text?: string, criteria?: array}>  Parameter code => result overrides.
     *     status is PASS, FAIL or NONE; a FAIL fails the whole test.
     */
    public function interpret(QcTest $test, array $values): array;
}
