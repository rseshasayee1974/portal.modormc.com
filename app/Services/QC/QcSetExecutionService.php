<?php

namespace App\Services\QC;

use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSet;
use App\Models\QC\QcTestSpecimen;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class QcSetExecutionService
{
    /**
     * Process and evaluate execution data for a multi-set test (e.g. 3 sets of 3 concrete cubes).
     */
    public function processExecution(QcTest $test, array $payload): QcTest
    {
        return DB::transaction(function () use ($test, $payload) {
            $test = QcTest::whereKey($test->id)->lockForUpdate()->firstOrFail();
            $test->fill(['approval_status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null]);
            // 1. Snapshot configuration if not already locked
            if (empty($test->configuration_snapshot) && $test->config) {
                $test->configuration_snapshot = $test->config->generateConfigurationSnapshot();
            }

            $test->test_date = $payload['test_date'] ?? $test->test_date ?? now();
            $test->remarks = $payload['remarks'] ?? $test->remarks;
            $test->tested_by = auth()->id() ?: ($test->tested_by ?: 1);

            $calculator = app(ConcreteCubeCalculator::class);
            $dimensions = $calculator->dimensions($test);
            $calculator->snapshot($test, $dimensions);
            $setsData = $payload['sets'] ?? [];

            foreach ($setsData as $sData) {
                $setId = $sData['id'] ?? null;
                $testSet = $setId ? QcTestSet::where('qc_test_id', $test->id)->find($setId) : null;
                if (!$testSet) {
                    throw ValidationException::withMessages(['sets' => 'Select a set belonging to this test.']);
                }

                // Update set level metadata
                if (isset($sData['casting_date'])) {
                    $testSet->casting_date = $sData['casting_date'];
                }
                if (isset($sData['place_of_casting'])) {
                    $testSet->place_of_casting = $sData['place_of_casting'];
                }
                if (isset($sData['testing_date'])) {
                    $testSet->testing_date = $sData['testing_date'];
                }
                if (isset($sData['client_sign_name'])) {
                    $testSet->client_sign_name = $sData['client_sign_name'];
                    if (!empty($sData['client_sign_name']) && !$testSet->client_signed_at) {
                        $testSet->client_signed_at = now();
                    }
                }
                if (isset($sData['qc_sign_name'])) {
                    $testSet->qc_sign_name = $sData['qc_sign_name'];
                    if (!empty($sData['qc_sign_name']) && !$testSet->qc_signed_at) {
                        $testSet->qc_signed_at = now();
                    }
                }

                $casting = Carbon::parse($testSet->casting_date ?: $test->sample->sample_date)->startOfDay();
                $testing = Carbon::parse($sData['testing_date'] ?? $payload['test_date'] ?? $test->test_date)->startOfDay();
                if ($testing->lt($casting)) {
                    throw ValidationException::withMessages(['sets' => 'Testing date cannot be before casting date.']);
                }
                $testSet->testing_date = $testing;
                $testSet->age_days = (int) $casting->diffInDays($testing);

                // Hardened testing: when a CTM is chosen it must hold a valid calibration on the testing date.
                if (!empty($sData['ctm_equipment_id'])) {
                    $equipment = QcLabEquipment::find($sData['ctm_equipment_id']);
                    if (!$equipment) {
                        throw ValidationException::withMessages(['sets' => 'Select a valid compression testing machine.']);
                    }
                    $calibration = app(EquipmentCalibrationGuard::class)->assertUsable(
                        $equipment,
                        $testing,
                        QcLabEquipment::TYPE_CTM,
                        (int) ($test->plant_id ?: $test->sample?->plant_id),
                        'sets'
                    );
                    $testSet->ctm_equipment_id = $equipment->id;
                    $testSet->ctm_calibration_ref = $calibration->reference();
                }

                // Process specimens in this set
                $specimensData = $sData['specimens'] ?? [];

                foreach ($specimensData as $specData) {
                    $specId = $specData['id'] ?? null;
                    $specimen = $specId ? QcTestSpecimen::where('qc_test_set_id', $testSet->id)->find($specId) : null;
                    if (!$specimen) {
                        throw ValidationException::withMessages(['sets' => 'Select specimens belonging to the selected set.']);
                    }
                    if ($specimen->excluded_from_result) continue;

                    $values = $calculator->observation(array_replace([
                        'weight_kg' => $specimen->weight_kg, 'load_kn' => $specimen->load_kn,
                        'measured_length_mm' => $specimen->measured_length_mm,
                        'measured_width_mm' => $specimen->measured_width_mm,
                        'measured_height_mm' => $specimen->measured_height_mm,
                    ], $specData), $dimensions);
                    $specimen->fill($values);
                    $specimen->identification_mark = $specData['identification_mark'] ?? $specimen->identification_mark;
                    $specimen->failure_type = $specData['failure_type'] ?? 'Normal';
                    $specimen->calculation_error = null;
                    $specimen->status = $values['weight_kg'] > 0 && $values['load_kn'] > 0 ? 'completed' : 'pending';
                    $specimen->save();
                    if ($specimen->status === 'completed') {
                        app(SpecimenLifecycleService::class)->markTested($specimen, $testing, $testSet->ctmEquipment?->name);
                    }
                }

                $all = $testSet->specimens()->get();
                // Hardened testing: damaged / discarded specimens never count towards the set result.
                $stored = $all->reject(fn ($specimen) => (bool) $specimen->excluded_from_result)->values();
                $minValid = min((int) config('qc_hardened.conformity.min_valid_specimens', 2), $all->count());
                $tooFew = $stored->count() < $all->count() && $stored->count() < max(1, $minValid);
                $complete = !$tooFew && $stored->count() >= 1 && $stored->every(fn ($specimen) => $specimen->weight_kg > 0 && $specimen->load_kn > 0 && $specimen->strength_mpa !== null);
                if ($stored->contains(fn ($specimen) => $specimen->weight_kg <= 0 || $specimen->load_kn <= 0)) {
                    throw ValidationException::withMessages(['sets' => 'Enter weight and failure load for every valid specimen.']);
                }
                $testSet->average_strength = $complete ? round($stored->avg('strength_mpa'), 2) : null;
                $testSet->status = 'pending';
                $testSet->error_reason = null;
                if ($tooFew) {
                    $testSet->status = 'incomplete';
                    $testSet->error_reason = "Only {$stored->count()} valid specimen(s) remain after damaged or discarded cubes; at least {$minValid} are required.";
                }
                if ($complete) {
                    $minimum = $testSet->min_strength ?? $testSet->target_strength;
                    $testSet->status = $minimum === null ? 'completed' : ($testSet->average_strength >= $minimum ? 'pass' : 'fail');
                    $outlier = $calculator->hasOutlier($stored->pluck('strength_mpa')->all());
                    if ($outlier) {
                        $testSet->status = 'retest';
                        $testSet->error_reason = "Specimen strength differs from the set average by more than {$calculator->variationLimitPercent()}%.";
                    }
                }

                $testSet->criteria_snapshot = [
                    'specimens_count' => $all->count(), 'excluded_specimens' => $all->count() - $stored->count(),
                    'avg_strength' => $testSet->average_strength, 'has_outlier' => $testSet->status === 'retest',
                    'min_valid_specimens' => $minValid, 'variation_limit_percent' => $calculator->variationLimitPercent(),
                    'min_strength' => $testSet->min_strength ?? $testSet->target_strength,
                    'ctm_calibration' => $testSet->ctm_calibration_ref,
                    'standard_reference' => $test->testType?->standard_reference ?: 'IS 516 / IS 456',
                ];
                $testSet->save();
                // Hardened testing: refresh IS 456 conformity / statistics once the result is committed.
                app(ConformityEvaluationService::class)->queueForSet($testSet);
                app(NonConformanceService::class)->queueForSet($testSet);
            }

            $statuses = $test->sets()->pluck('status');
            // An "incomplete" set (too few valid specimens) needs retesting, e.g. by core or NDT.
            $test->overall_status = $statuses->contains(fn ($status) => !in_array($status, ['pass', 'fail', 'completed', 'retest', 'incomplete'], true)) ? 'pending'
                : ($statuses->contains(fn ($status) => in_array($status, ['retest', 'incomplete'], true)) ? 'retest' : ($statuses->contains('fail') ? 'fail' : 'pass'));
            $test->evaluated_at = $test->overall_status === 'pending' ? null : now();
            $test->test_date = $test->sets()->whereIn('status', ['pass', 'fail', 'completed', 'retest'])->max('testing_date');
            $test->save();

            return $test;
        });
    }
}
