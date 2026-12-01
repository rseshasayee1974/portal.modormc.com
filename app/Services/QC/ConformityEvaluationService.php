<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:54:41 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\ConcreteGrade;
use App\Models\QC\QcConformityGroup;
use App\Models\QC\QcConformityGroupItem;
use App\Models\QC\QcGradeStatistic;
use App\Models\QC\QcTestSet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * IS 456 Table 11 conformity and rolling standard deviation per plant and grade.
 *
 * Eligible results are evaluated sets of acceptance-age tests (default 28 days) with status
 * pass or fail; the sample result is the set average. Results are ordered by casting date and
 * cut into consecutive, non-overlapping groups (default 4). A full group is evaluated; the last
 * incomplete group stays "open". Rebuilding is deterministic and idempotent, so it is simply
 * re-run whenever a result of that plant and grade changes.
 */
class ConformityEvaluationService
{
    /**
     * Rebuild after the surrounding transaction commits (or now, when none is open).
     */
    public function queueForSet(QcTestSet $set): void
    {
        $setId = $set->id;
        DB::afterCommit(function () use ($setId) {
            $fresh = QcTestSet::with('test.sample')->find($setId);
            if ($fresh) {
                $this->refreshForSet($fresh);
            }
        });
    }

    public function refreshForSet(QcTestSet $set): void
    {
        $set->loadMissing('test.sample');
        $test = $set->test;
        $gradeId = $test?->sample?->concrete_grade_id;

        if (!$test || (int) $test->age_days !== $this->acceptanceAge()) {
            if ($set->conformity_status !== 'not_applicable') {
                $set->forceFill(['conformity_status' => 'not_applicable'])->saveQuietly();
            }
            return;
        }

        if ($gradeId) {
            $this->rebuild((int) $test->plant_id, (int) $gradeId);
        }
    }

    /**
     * Recompute statistics and every conformity group of one plant and grade.
     */
    public function rebuild(int $plantId, int $gradeId): void
    {
        $age = $this->acceptanceAge();

        DB::transaction(function () use ($plantId, $gradeId, $age) {
            $grade = ConcreteGrade::withTrashed()->where('plant_id', $plantId)->lockForUpdate()->findOrFail($gradeId);
            $results = $this->eligibleResults($plantId, $gradeId, $age);
            $statistic = $this->refreshStatistics($plantId, $gradeId, $age, $results, $grade);
            $fck = $grade?->characteristic_strength_mpa !== null ? (float) $grade->characteristic_strength_mpa : null;

            // Results no longer eligible lose their group membership and conformity status.
            $eligibleIds = $results->pluck('id')->all();
            $stale = QcConformityGroupItem::whereHas('group', fn ($q) => $q->where('plant_id', $plantId)->where('concrete_grade_id', $gradeId)->where('age_days', $age))
                ->whereNotIn('qc_test_set_id', $eligibleIds ?: [0])
                ->pluck('qc_test_set_id');
            QcConformityGroupItem::whereIn('qc_test_set_id', $stale)->delete();
            QcTestSet::whereIn('id', $stale)->update(['conformity_status' => null]);

            if ($fck === null || $fck <= 0) {
                QcTestSet::whereIn('id', $eligibleIds)->update(['conformity_status' => 'not_applicable']);
                return;
            }

            $size = max(1, (int) config('qc_hardened.conformity.group_size', 4));
            $chunks = $results->values()->chunk($size)->values();
            $currentCriteria = $this->criteria($fck, $statistic);
            $previousGroups = QcConformityGroup::where('plant_id', $plantId)->where('concrete_grade_id', $gradeId)
                ->where('age_days', $age)->get()->keyBy('group_no');

            foreach ($chunks as $index => $chunk) {
                $groupNo = $index + 1;
                $full = $chunk->count() === $size;
                $previous = $previousGroups->get($groupNo);
                $setIds = $chunk->pluck('id')->values()->all();
                $criteria = $full && in_array($previous?->status, ['pass', 'fail'], true)
                    && ($previous->criteria_snapshot['set_ids'] ?? null) === $setIds
                    ? $previous->criteria_snapshot : $currentCriteria;
                $strengths = $chunk->map(fn ($r) => (float) $r->average_strength);
                $mean = round($strengths->avg(), 2);
                $minimum = round($strengths->min(), 2);
                $meanOk = $mean + 1e-9 >= $criteria['required_mean_mpa'];
                $individualOk = $minimum + 1e-9 >= $criteria['required_min_individual_mpa'];

                $group = QcConformityGroup::updateOrCreate(
                    ['plant_id' => $plantId, 'concrete_grade_id' => $gradeId, 'age_days' => $age, 'group_no' => $groupNo],
                    [
                        'fck_mpa' => $criteria['fck_mpa'],
                        'sd_used_mpa' => $criteria['sd_mpa'],
                        'sd_source' => $criteria['sd_source'],
                        'required_mean_mpa' => $criteria['required_mean_mpa'],
                        'required_min_individual_mpa' => $criteria['required_min_individual_mpa'],
                        'actual_mean_mpa' => $mean,
                        'actual_min_individual_mpa' => $minimum,
                        'status' => $full ? ($meanOk && $individualOk ? 'pass' : 'fail') : 'open',
                        'criteria_snapshot' => $criteria + ['group_size' => $size, 'set_ids' => $chunk->pluck('id')->values()->all()],
                        'evaluated_at' => $full ? now() : null,
                    ]
                );

                // Rebuild membership from scratch (avoids unique clashes when results reorder).
                QcConformityGroupItem::where('conformity_group_id', $group->id)
                    ->orWhereIn('qc_test_set_id', $chunk->pluck('id'))
                    ->delete();
                foreach ($chunk->values() as $position => $result) {
                    QcConformityGroupItem::create(
                        [
                            'qc_test_set_id' => $result->id,
                            'conformity_group_id' => $group->id,
                            'sequence_no' => $position + 1,
                            'sample_strength_mpa' => round((float) $result->average_strength, 2),
                            'individual_ok' => (float) $result->average_strength + 1e-9 >= $criteria['required_min_individual_mpa'],
                        ]
                    );
                }

                $status = $full ? $group->status : 'pending';
                QcTestSet::whereIn('id', $chunk->pluck('id'))->update(['conformity_status' => $status]);
                if ($group->status === 'fail') {
                    app(NonConformanceService::class)->raiseForGroup($group);
                }
            }

            // Drop groups beyond the current count (results were withdrawn).
            QcConformityGroup::where('plant_id', $plantId)->where('concrete_grade_id', $gradeId)->where('age_days', $age)
                ->where('group_no', '>', $chunks->count())
                ->get()
                ->each(function (QcConformityGroup $group) {
                    $group->items()->delete();
                    $group->forceDelete();
                });
        });
    }

    /**
     * Table 11 limits for a grade, with the SD source used.
     *
     * @return array{fck_mpa: float, sd_mpa: float, sd_source: string, sd_multiplier: float, mean_margin: float,
     *     individual_margin: float, required_mean_mpa: float, required_min_individual_mpa: float, standard: string}
     */
    public function criteria(float $fck, ?QcGradeStatistic $statistic = null, ?float $assumedSd = null): array
    {
        $config = config('qc_hardened.conformity');
        $band = collect($config['bands'])->first(fn ($b) => $b['max_fck'] === null || $fck <= (float) $b['max_fck']);
        $multiplier = (float) ($config['sd_multiplier'] ?? 0.825);

        $established = $statistic && $statistic->sd_source === 'established' && $statistic->sd_mpa !== null;
        $sd = $established ? (float) $statistic->sd_mpa : ($assumedSd ?? (float) ($statistic?->sd_mpa ?? $this->assumedSd($fck)));

        // IS 456 Table 11: fck + 0.825 x SD, rounded off to the nearest 0.5 N/mm2, or fck + margin, whichever is greater.
        $statistical = round(($fck + $multiplier * $sd) * 2) / 2;
        $requiredMean = max($statistical, $fck + (float) $band['mean_margin']);

        return [
            'fck_mpa' => $fck,
            'sd_mpa' => round($sd, 3),
            'sd_source' => $established ? 'established' : 'assumed',
            'sd_multiplier' => $multiplier,
            'mean_margin' => (float) $band['mean_margin'],
            'individual_margin' => (float) $band['individual_margin'],
            'required_mean_mpa' => round($requiredMean, 2),
            'required_min_individual_mpa' => round($fck - (float) $band['individual_margin'], 2),
            'standard' => 'IS 456 Table 11 (configured limits)',
        ];
    }

    public function assumedSd(float $fck, ?ConcreteGrade $grade = null): float
    {
        if ($grade?->assumed_sd_mpa !== null) {
            return (float) $grade->assumed_sd_mpa;
        }
        $band = collect(config('qc_hardened.assumed_sd'))->first(fn ($b) => $b['max_fck'] === null || $fck <= (float) $b['max_fck']);

        return (float) ($band['sd'] ?? 5.0);
    }

    public function acceptanceAge(): int
    {
        return (int) config('qc_hardened.acceptance_age_days', 28);
    }

    /**
     * @return Collection<int, object{id: int, average_strength: float, cast_on: string}>
     */
    private function eligibleResults(int $plantId, int $gradeId, int $age): Collection
    {
        return DB::table('mm_qc_test_sets as s')
            ->join('mm_qc_tests as t', 't.id', '=', 's.qc_test_id')
            ->join('mm_qc_samples as m', 'm.id', '=', 't.sample_id')
            ->whereNull('s.deleted_at')->whereNull('t.deleted_at')->whereNull('m.deleted_at')
            ->where('t.plant_id', $plantId)
            ->where('m.concrete_grade_id', $gradeId)
            ->where('t.age_days', $age)
            ->whereIn('s.status', ['pass', 'fail'])
            ->whereNotNull('s.average_strength')
            ->orderBy(DB::raw('COALESCE(s.casting_date, m.sample_date)'))
            ->orderBy('s.id')
            ->get(['s.id', 's.average_strength', DB::raw('COALESCE(s.casting_date, m.sample_date) as cast_on')]);
    }

    /**
     * Rolling mean / SD over the latest results; one snapshot row per day.
     */
    private function refreshStatistics(int $plantId, int $gradeId, int $age, Collection $results, ?ConcreteGrade $grade): QcGradeStatistic
    {
        $minResults = (int) config('qc_hardened.conformity.established_sd_min_results', 30);
        $latest = $results->slice(-$minResults)->values();
        $values = $latest->map(fn ($r) => (float) $r->average_strength);
        $count = $values->count();
        $mean = $count ? $values->avg() : null;
        $sampleSd = $count >= 2 ? sqrt($values->sum(fn ($v) => ($v - $mean) ** 2) / ($count - 1)) : null;
        $established = $count >= $minResults && $sampleSd !== null;
        $fck = $grade?->characteristic_strength_mpa !== null ? (float) $grade->characteristic_strength_mpa : null;

        $statistic = QcGradeStatistic::where('plant_id', $plantId)->where('concrete_grade_id', $gradeId)->where('age_days', $age)
            ->whereDate('computed_at', now()->toDateString())
            ->first() ?? new QcGradeStatistic(['plant_id' => $plantId, 'concrete_grade_id' => $gradeId, 'age_days' => $age]);

        $statistic->fill([
            'result_count' => $results->count(),
            'mean_mpa' => $mean !== null ? round($mean, 2) : null,
            'sd_mpa' => $established ? round($sampleSd, 3) : ($fck ? $this->assumedSd($fck, $grade) : ($sampleSd !== null ? round($sampleSd, 3) : null)),
            'sd_source' => $established ? 'established' : 'assumed',
            'period_from' => $latest->first()?->cast_on ? substr($latest->first()->cast_on, 0, 10) : null,
            'period_to' => $latest->last()?->cast_on ? substr($latest->last()->cast_on, 0, 10) : null,
            'computed_at' => now(),
        ])->save();

        return $statistic;
    }
}
