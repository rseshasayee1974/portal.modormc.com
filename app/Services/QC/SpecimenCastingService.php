<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:07:03 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\QC\QcSample;
use App\Models\QC\QcSpecimenEvent;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSet;
use App\Models\QC\QcTestSpecimen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Registers cast specimens for a sample: makes sure every cube test has its sets and
 * specimens, gives each specimen a unique code and records the "cast" custody event.
 * Idempotent: specimens that already have a code are left untouched.
 */
class SpecimenCastingService
{
    public function __construct(private ConcreteCubeCalculator $cubeCalculator)
    {
    }

    /**
     * @return int Number of specimens newly registered.
     */
    public function castSample(QcSample $sample, ?int $userId = null): int
    {
        $userId ??= auth()->id();

        return DB::transaction(function () use ($sample, $userId) {
            $sample = QcSample::whereKey($sample->id)->lockForUpdate()->firstOrFail();
            $registered = 0;
            $tests = $sample->tests()->with(['testType', 'sample', 'config.milestones', 'sets.specimens'])->orderBy('age_days')->get();

            foreach ($tests as $test) {
                if (!$this->isCubeTest($test)) {
                    continue;
                }
                if ($test->sets->isEmpty()) {
                    $test->ensureSetsAndSpecimensInitialized();
                    $test->load('sets.specimens');
                }
                foreach ($test->sets as $set) {
                    foreach ($set->specimens as $specimen) {
                        if ($specimen->specimen_code) {
                            continue;
                        }
                        $this->register($sample, $test, $set, $specimen, $userId);
                        $registered++;
                    }
                }
            }

            return $registered;
        });
    }

    public function isCubeTest(QcTest $test): bool
    {
        $family = $test->testType?->test_family;

        return $family === 'cube_compressive' || ($family === null && $this->cubeCalculator->supports($test));
    }

    /**
     * Unique, human-readable code: {prefix}-{yymmdd cast}-{test id}-{age}D-{specimen no}, e.g. CB-261130-1542-28D-3.
     */
    public function codeFor(QcTest $test, QcTestSet $set, QcTestSpecimen $specimen, ?Carbon $castOn = null): string
    {
        $prefix = strtoupper((string) config('qc_hardened.specimen_code_prefix', 'CB'));
        $castOn ??= Carbon::parse($set->casting_date ?? $test->sample?->sample_date ?? now());
        // Nominal age: a set's age_days is overwritten with the actual age once it has been tested.
        $age = (int) ($set->milestone?->age_days ?? $test->age_days ?? $set->age_days ?? 0);

        return sprintf('%s-%s-%d-%dD-%d', $prefix, $castOn->format('ymd'), $test->id, $age, $specimen->specimen_index);
    }

    private function register(QcSample $sample, QcTest $test, QcTestSet $set, QcTestSpecimen $specimen, ?int $userId): void
    {
        $castAt = Carbon::parse($sample->sample_date ?? $set->casting_date ?? now());

        $specimen->forceFill([
            'specimen_code' => $this->codeFor($test, $set, $specimen, $castAt),
            'lifecycle_status' => $specimen->lifecycle_status ?: ($specimen->status === 'completed' ? 'tested' : 'cast'),
        ])->save();

        QcSpecimenEvent::create([
            'specimen_id' => $specimen->id,
            'event' => 'cast',
            'event_at' => $castAt,
            'location' => $set->place_of_casting ?: $sample->source_location,
            'performed_by' => $userId,
        ]);
    }
}
