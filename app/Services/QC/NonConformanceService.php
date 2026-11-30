<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:00:42 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\DashboardAlert;
use App\Models\Plant;
use App\Models\QC\QcConformityGroup;
use App\Models\QC\QcNonConformance;
use App\Models\QC\QcTestSet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Raises, numbers, de-duplicates and closes non-conformance reports (NCR / CAPA) for
 * hardened concrete testing.
 *
 * Automatic sources: a failed set ("test_set"), a set needing retest because of specimen
 * variation or too few valid cubes ("specimen_variation"), a failed IS 456 conformity group
 * ("conformity_group") and an overdue set ("overdue"). Each source raises at most one NCR,
 * even after it is closed, so re-saving results never floods the register.
 */
class NonConformanceService
{
    public const OPENED_ALERT = 'qc_ncr_opened';
    public const CLOSED_ALERT = 'qc_ncr_closed';

    /**
     * Raise NCRs for a set after its result was saved (runs after the transaction commits).
     */
    public function queueForSet(QcTestSet $set): void
    {
        $setId = $set->id;
        DB::afterCommit(function () use ($setId) {
            $fresh = QcTestSet::with(['test.sample', 'test.testType'])->find($setId);
            if ($fresh) {
                $this->raiseForSet($fresh);
            }
        });
    }

    public function raiseForSet(QcTestSet $set, ?int $userId = null): ?QcNonConformance
    {
        $set->loadMissing(['test.sample', 'test.testType']);
        $test = $set->test;
        if (!$test) {
            return null;
        }
        $age = (int) ($test->age_days ?? $set->age_days);
        $acceptance = (int) config('qc_hardened.acceptance_age_days', 28);
        $label = trim(($test->testType?->name ?? 'Cube test').' '.$test->test_no);

        return match ($set->status) {
            'fail' => $this->raise('test_set', $set, null, [
                'severity' => $age >= $acceptance ? 'major' : 'minor',
                'description' => sprintf(
                    '%s (%d-day) failed: average %.2f MPa against a minimum of %.2f MPa.',
                    $label, $age, (float) $set->average_strength, (float) ($set->min_strength ?? $set->target_strength)
                ),
            ], $userId),
            'retest', 'incomplete' => $this->raise('specimen_variation', $set, null, [
                'severity' => 'minor',
                'description' => sprintf('%s (%d-day) needs a retest: %s', $label, $age,
                    $set->error_reason ?: 'specimen results are not valid for evaluation.'),
            ], $userId),
            default => null,
        };
    }

    public function raiseForGroup(QcConformityGroup $group, ?int $userId = null): ?QcNonConformance
    {
        if ($group->status !== 'fail') {
            return null;
        }
        $group->loadMissing('concreteGrade');

        return $this->raise('conformity_group', null, $group, [
            'severity' => 'critical',
            'description' => sprintf(
                'IS 456 conformity group %d of %s does not conform: mean %.2f MPa (required %.2f), lowest result %.2f MPa (minimum %.2f).',
                $group->group_no, $group->concreteGrade?->name ?? 'grade', (float) $group->actual_mean_mpa,
                (float) $group->required_mean_mpa, (float) $group->actual_min_individual_mpa, (float) $group->required_min_individual_mpa
            ),
        ], $userId);
    }

    public function raiseOverdue(QcTestSet $set, int $daysOverdue, ?int $userId = null): ?QcNonConformance
    {
        $set->loadMissing(['test.sample', 'test.testType']);

        return $this->raise('overdue', $set, null, [
            'severity' => 'minor',
            'description' => sprintf(
                '%s (%d-day) was due on %s and is %d day(s) overdue; the age-specific result can no longer be obtained in the permitted window.',
                $set->test?->test_no ?? 'Test', (int) ($set->test?->age_days ?? $set->age_days),
                Carbon::parse($set->scheduled_testing_date)->toDateString(), $daysOverdue
            ),
        ], $userId);
    }

    /**
     * Manually raised NCR (from the register).
     */
    public function raiseManual(int $plantId, array $data, ?int $userId = null): QcNonConformance
    {
        return DB::transaction(fn () => $this->create($plantId, array_merge($data, ['source_type' => 'manual']), $userId));
    }

    /**
     * @throws ValidationException
     */
    public function close(QcNonConformance $ncr, array $data, ?int $userId = null): QcNonConformance
    {
        if ($ncr->isClosed()) {
            throw ValidationException::withMessages(['decision' => 'This NCR is already closed.']);
        }
        $rootCause = trim((string) ($data['root_cause'] ?? $ncr->root_cause));
        $corrective = trim((string) ($data['corrective_action'] ?? $ncr->corrective_action));
        if ($ncr->severity !== 'minor' && ($rootCause === '' || $corrective === '')) {
            throw ValidationException::withMessages(['root_cause' => 'Record the root cause and corrective action before closing a major or critical NCR.']);
        }
        $open = $ncr->investigationSamples()->whereHas('tests', fn ($q) => $q->whereIn('overall_status', ['pending', 'retest']))->exists();
        if ($open) {
            throw ValidationException::withMessages(['decision' => 'Complete the investigation tests before closing this NCR.']);
        }
        $userId ??= auth()->id();

        $ncr->fill([
            'root_cause' => $rootCause ?: null,
            'corrective_action' => $corrective ?: null,
            'preventive_action' => $data['preventive_action'] ?? $ncr->preventive_action,
            'decision' => $data['decision'],
            'closure_remarks' => $data['closure_remarks'] ?? null,
            'status' => 'closed',
            'closed_by' => $userId,
            'closed_at' => now(),
            'updated_by' => $userId,
        ])->save();

        $this->alert($ncr, self::CLOSED_ALERT, sprintf('NCR %s closed: %s.', $ncr->ncr_no, str_replace('_', ' ', $ncr->decision)));

        return $ncr;
    }

    /**
     * Next number for a plant: NCR-YYMMDD-0001 (sequence per plant and day).
     */
    public function nextNumber(int $plantId, ?Carbon $on = null): string
    {
        $prefix = 'NCR-'.($on ?? now())->format('ymd').'-';
        $last = QcNonConformance::withTrashed()->where('plant_id', $plantId)->where('ncr_no', 'like', $prefix.'%')
            ->lockForUpdate()->orderByDesc('ncr_no')->value('ncr_no');
        $sequence = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function raise(string $source, ?QcTestSet $set, ?QcConformityGroup $group, array $data, ?int $userId): ?QcNonConformance
    {
        $plantId = (int) ($group?->plant_id ?? $set?->test?->plant_id);
        if (!$plantId) {
            return null;
        }

        return DB::transaction(function () use ($source, $set, $group, $data, $userId, $plantId) {
            $exists = QcNonConformance::where('plant_id', $plantId)->where('source_type', $source)
                ->when($set, fn ($q) => $q->where('qc_test_set_id', $set->id))
                ->when($group, fn ($q) => $q->where('conformity_group_id', $group->id))
                ->lockForUpdate()
                ->exists();
            if ($exists) {
                return null;
            }

            $sample = $set?->test?->sample;

            return $this->create($plantId, $data + [
                'source_type' => $source,
                'qc_test_id' => $set?->test?->id,
                'qc_test_set_id' => $set?->id,
                'conformity_group_id' => $group?->id,
                'customer_id' => $sample?->customer_id,
                'dispatch_id' => $sample?->dispatch_id,
                'concrete_grade_id' => $group?->concrete_grade_id ?? $sample?->concrete_grade_id,
            ], $userId);
        });
    }

    private function create(int $plantId, array $data, ?int $userId): QcNonConformance
    {
        $userId ??= auth()->id();
        $ncr = QcNonConformance::create($data + [
            'plant_id' => $plantId,
            'ncr_no' => $this->nextNumber($plantId),
            'status' => 'open',
            'raised_by' => $userId,
            'created_by' => $userId,
        ]);

        $this->alert($ncr, self::OPENED_ALERT, sprintf('NCR %s raised (%s): %s', $ncr->ncr_no, $ncr->severity, $ncr->description));

        return $ncr;
    }

    private function alert(QcNonConformance $ncr, string $type, string $message): void
    {
        DashboardAlert::create([
            'type' => $type,
            'status' => 'active',
            'message' => mb_substr($message, 0, 1000),
            'plant_id' => $ncr->plant_id,
            'entity_id' => Plant::whereKey($ncr->plant_id)->value('entity_id'),
            'date_time_on' => now(),
        ]);
    }
}
