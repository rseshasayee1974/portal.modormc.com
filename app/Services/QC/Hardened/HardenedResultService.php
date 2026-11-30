<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:11:52 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTest;
use App\Models\QC\QcTestResult;
use Illuminate\Support\Collection;

/**
 * Applies the family calculator of a hardened test to the results the generic formula path
 * has just written. Tests without a calculator family are left untouched.
 */
class HardenedResultService
{
    /**
     * @param  Collection<int, \App\Models\QC\QcTestParameter>  $parameters  keyed by id
     * @param  array<int, list<float>>  $valuesByParameterId
     * @return bool|null true when a calculator failed the test, false when it evaluated without failure,
     *     null when no calculator applies.
     */
    public function apply(QcTest $test, Collection $parameters, array $valuesByParameterId): ?bool
    {
        $test->loadMissing(['testType', 'sample.concreteGrade']);
        $class = HardenedCalculators::map()[$test->testType?->test_family] ?? null;
        if (!$class) {
            return null;
        }

        $values = [];
        foreach ($parameters as $id => $parameter) {
            if ($parameter->code) {
                $values[strtoupper($parameter->code)] = array_values(array_map('floatval', $valuesByParameterId[$id] ?? []));
            }
        }

        $overrides = app($class)->interpret($test, $values);
        $failed = false;
        $evaluated = false;
        foreach ($overrides as $code => $override) {
            $parameter = $parameters->first(fn ($p) => strtoupper((string) $p->code) === $code);
            if (!$parameter) {
                continue;
            }
            $result = QcTestResult::where('qc_test_id', $test->id)->where('parameter_id', $parameter->id)->first();
            if (!$result) {
                continue;
            }
            $changes = [];
            if (isset($override['status'])) {
                $changes['status'] = $override['status'];
                $evaluated = $evaluated || $override['status'] !== 'NONE';
                $failed = $failed || $override['status'] === 'FAIL';
            }
            if (isset($override['text'])) {
                $changes['final_text'] = mb_substr($override['text'], 0, 255);
            }
            if (isset($override['criteria'])) {
                $changes['criteria_snapshot'] = array_merge((array) ($result->criteria_snapshot ?? []), $override['criteria']);
            }
            if ($changes) {
                $result->update($changes);
            }
        }

        return $evaluated || $failed ? $failed : false;
    }
}
