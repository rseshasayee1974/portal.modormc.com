<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:55:42 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\ConcreteGrade;
use App\Models\QC\QcConformityGroup;
use App\Models\QC\QcGradeStatistic;
use App\Services\PlantContextService;
use App\Services\QC\ConformityEvaluationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Hardened concrete testing – IS 456 Table 11 conformity and standard deviation per grade.
 */
class QCConformityController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_CONFORMITY';

    public function index(Request $request, ConformityEvaluationService $conformity)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();
        $age = $conformity->acceptanceAge();

        $filters = $request->validate([
            'grade_id' => ['nullable', 'integer', Rule::exists('mm_concrete_grades', 'id')->where('plant_id', $plantId)],
        ]);

        $gradeIds = QcConformityGroup::where('plant_id', $plantId)->where('age_days', $age)->distinct()->pluck('concrete_grade_id')
            ->merge(QcGradeStatistic::where('plant_id', $plantId)->where('age_days', $age)->distinct()->pluck('concrete_grade_id'))
            ->unique()->values();

        $grades = ConcreteGrade::withTrashed()->whereIn('id', $gradeIds)->orderBy('characteristic_strength_mpa')->orderBy('name')->get()
            ->map(function (ConcreteGrade $grade) use ($plantId, $age, $conformity) {
                $statistic = QcGradeStatistic::where('plant_id', $plantId)->where('concrete_grade_id', $grade->id)->where('age_days', $age)
                    ->latest('computed_at')->first();
                $groups = QcConformityGroup::where('plant_id', $plantId)->where('concrete_grade_id', $grade->id)->where('age_days', $age)
                    ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
                $fck = $grade->characteristic_strength_mpa !== null ? (float) $grade->characteristic_strength_mpa : null;
                $criteria = $fck ? $conformity->criteria($fck, $statistic, $statistic ? null : $conformity->assumedSd($fck, $grade)) : null;
                $latest = QcConformityGroup::where('plant_id', $plantId)->where('concrete_grade_id', $grade->id)->where('age_days', $age)
                    ->whereIn('status', ['pass', 'fail'])->orderByDesc('group_no')->first();
                $openResults = (int) QcConformityGroup::where('plant_id', $plantId)->where('concrete_grade_id', $grade->id)->where('age_days', $age)
                    ->where('status', 'open')->withCount('items')->first()?->items_count;

                return [
                    'id' => $grade->id,
                    'name' => $grade->name,
                    'fck' => $fck,
                    'results' => $statistic?->result_count ?? 0,
                    'mean' => $statistic?->mean_mpa !== null ? (float) $statistic->mean_mpa : null,
                    'sd' => $statistic?->sd_mpa !== null ? (float) $statistic->sd_mpa : null,
                    'sd_source' => $statistic?->sd_source ?? 'assumed',
                    'required_mean' => $criteria['required_mean_mpa'] ?? null,
                    'required_min_individual' => $criteria['required_min_individual_mpa'] ?? null,
                    'groups_pass' => (int) ($groups['pass'] ?? 0),
                    'groups_fail' => (int) ($groups['fail'] ?? 0),
                    'groups_open' => (int) ($groups['open'] ?? 0),
                    'latest_status' => $latest?->status,
                    'computed_at' => $statistic?->computed_at?->format('Y-m-d H:i'),
                    // How the limits are built, for the "acceptance limits" explanation.
                    'limits' => $criteria ? [
                        'sd_multiplier' => $criteria['sd_multiplier'],
                        'statistical_mean' => round(($fck + $criteria['sd_multiplier'] * $criteria['sd_mpa']) * 2) / 2,
                        'margin_mean' => $fck + $criteria['mean_margin'],
                        'mean_margin' => $criteria['mean_margin'],
                        'individual_margin' => $criteria['individual_margin'],
                    ] : null,
                    'open_results' => $openResults,
                ];
            })->values();

        $selected = $filters['grade_id'] ?? $grades->first()['id'] ?? null;
        $groups = $selected ? QcConformityGroup::where('plant_id', $plantId)->where('concrete_grade_id', $selected)->where('age_days', $age)
            ->with(['items.testSet:id,qc_test_id,casting_date,testing_date,average_strength',
                'items.testSet.test:id,sample_id,test_no',
                'items.testSet.test.sample:id,sample_no,site_name,customer_id',
                'items.testSet.test.sample.customer:id,legal_name'])
            ->orderByDesc('group_no')
            ->get()
            ->map(fn (QcConformityGroup $group) => [
                'id' => $group->id,
                'group_no' => $group->group_no,
                'status' => $group->status,
                'fck' => (float) $group->fck_mpa,
                'sd_used' => $group->sd_used_mpa !== null ? (float) $group->sd_used_mpa : null,
                'sd_source' => $group->sd_source,
                'required_mean' => $group->required_mean_mpa !== null ? (float) $group->required_mean_mpa : null,
                'required_min_individual' => $group->required_min_individual_mpa !== null ? (float) $group->required_min_individual_mpa : null,
                'actual_mean' => $group->actual_mean_mpa !== null ? (float) $group->actual_mean_mpa : null,
                'actual_min' => $group->actual_min_individual_mpa !== null ? (float) $group->actual_min_individual_mpa : null,
                'evaluated_at' => $group->evaluated_at?->format('Y-m-d H:i'),
                'items' => $group->items->map(fn ($item) => [
                    'sequence_no' => $item->sequence_no,
                    'strength' => (float) $item->sample_strength_mpa,
                    'individual_ok' => (bool) $item->individual_ok,
                    'test_id' => $item->testSet?->test?->id,
                    'test_no' => $item->testSet?->test?->test_no,
                    'sample_no' => $item->testSet?->test?->sample?->sample_no,
                    'customer' => $item->testSet?->test?->sample?->customer?->legal_name,
                    'site' => $item->testSet?->test?->sample?->site_name,
                    'cast_on' => $item->testSet?->casting_date?->toDateString(),
                ])->values(),
            ])->values() : collect();

        return Inertia::render('Quality/Hardened/Conformity', [
            'grades' => $grades,
            'groups' => $groups,
            'selectedGradeId' => $selected ? (int) $selected : null,
            'acceptanceAge' => $age,
            'groupSize' => (int) config('qc_hardened.conformity.group_size', 4),
            'establishedAfter' => (int) config('qc_hardened.conformity.established_sd_min_results', 30),
        ]);
    }
}
