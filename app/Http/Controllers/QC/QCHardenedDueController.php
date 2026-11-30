<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:44:10 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSet;
use App\Services\PlantContextService;
use App\Services\QC\SpecimenLifecycleService;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Hardened concrete testing – sets due for crushing: overdue, today and the next 7 days.
 */
class QCHardenedDueController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_TEST';

    private const LIMIT = 500;

    private const LOOKAHEAD_DAYS = 7;

    public function index(SpecimenLifecycleService $lifecycle)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();
        $timezone = request()->attributes->get('entity_timezone', config('app.timezone'));
        $today = Carbon::now($timezone)->startOfDay();
        $windows = config('qc_hardened.age_tolerance_hours', []);

        $sets = QcTestSet::query()
            ->where('status', 'pending')
            ->whereNotNull('scheduled_testing_date')
            ->whereDate('scheduled_testing_date', '<=', $today->copy()->addDays(self::LOOKAHEAD_DAYS)->toDateString())
            ->whereHas('test', fn ($q) => $q->where('plant_id', $plantId)->where('overall_status', 'pending'))
            ->with([
                'test:id,sample_id,plant_id,test_no,age_days,test_type_id',
                'test.testType:id,name',
                'test.sample:id,sample_no,concrete_grade_id,customer_id,site_name,structure_element,sample_origin',
                'test.sample.concreteGrade:id,name',
                'test.sample.customer:id,legal_name',
                'specimens:id,qc_test_set_id,specimen_code,lifecycle_status,status,excluded_from_result',
            ])
            ->orderBy('scheduled_testing_date')
            ->orderBy('id')
            ->limit(self::LIMIT + 1)
            ->get();

        $truncated = $sets->count() > self::LIMIT;
        $rows = $sets->take(self::LIMIT)->map(function (QcTestSet $set) use ($today, $windows, $lifecycle) {
            $due = Carbon::parse($set->scheduled_testing_date)->startOfDay();
            $age = (int) ($set->test?->age_days ?? $set->age_days);
            $states = $set->specimens->map(fn ($s) => $s->excluded_from_result ? 'excluded' : $lifecycle->statusOf($s));
            $sample = $set->test?->sample;

            return [
                'set_id' => $set->id,
                'test_id' => $set->test?->id,
                'test_no' => $set->test?->test_no,
                'test_type' => $set->test?->testType?->name,
                'sample_no' => $sample?->sample_no,
                'grade' => $sample?->concreteGrade?->name,
                'customer' => $sample?->customer?->legal_name,
                'site' => $sample?->site_name,
                'structure_element' => $sample?->structure_element,
                'age_days' => $age,
                'age_label' => $set->age_label ?: "{$age} Days",
                'cast_on' => $set->casting_date?->toDateString(),
                'due_on' => $due->toDateString(),
                'window_hours' => $windows[$age] ?? null,
                'bucket' => $due->lt($today) ? 'overdue' : ($due->equalTo($today) ? 'today' : 'upcoming'),
                'days_overdue' => $due->lt($today) ? (int) $due->diffInDays($today) : 0,
                'specimens' => $set->specimens->count(),
                'ready' => $states->filter(fn ($s) => in_array($s, ['curing', 'received', 'demoulded'], true))->count(),
                'not_at_lab' => $states->filter(fn ($s) => in_array($s, ['cast', 'in_transit'], true))->count(),
                'excluded' => $states->filter(fn ($s) => $s === 'excluded' || $s === 'damaged' || $s === 'discarded')->count(),
                'codes' => $set->specimens->pluck('specimen_code')->filter()->values(),
            ];
        })->values();

        // Tests scheduled before cubes were registered at sampling have no sets yet.
        $legacy = QcTest::query()
            ->where('plant_id', $plantId)
            ->where('overall_status', 'pending')
            ->whereDoesntHave('sets')
            ->whereNotNull('scheduled_date')
            ->whereDate('scheduled_date', '<=', $today->copy()->addDays(self::LOOKAHEAD_DAYS)->toDateString())
            ->with([
                'testType:id,name',
                'sample:id,sample_no,sample_date,concrete_grade_id,customer_id,site_name,structure_element',
                'sample.concreteGrade:id,name',
                'sample.customer:id,legal_name',
            ])
            ->orderBy('scheduled_date')
            ->limit(self::LIMIT)
            ->get()
            ->map(function (QcTest $test) use ($today, $windows) {
                $due = Carbon::parse($test->scheduled_date)->startOfDay();
                $age = (int) $test->age_days;

                return [
                    'set_id' => null,
                    'test_id' => $test->id,
                    'test_no' => $test->test_no,
                    'test_type' => $test->testType?->name,
                    'sample_no' => $test->sample?->sample_no,
                    'grade' => $test->sample?->concreteGrade?->name,
                    'customer' => $test->sample?->customer?->legal_name,
                    'site' => $test->sample?->site_name,
                    'structure_element' => $test->sample?->structure_element,
                    'age_days' => $age,
                    'age_label' => "{$age} Days",
                    'cast_on' => $test->sample?->sample_date?->toDateString(),
                    'due_on' => $due->toDateString(),
                    'window_hours' => $windows[$age] ?? null,
                    'bucket' => $due->lt($today) ? 'overdue' : ($due->equalTo($today) ? 'today' : 'upcoming'),
                    'days_overdue' => $due->lt($today) ? (int) $due->diffInDays($today) : 0,
                    'specimens' => 0, 'ready' => 0, 'not_at_lab' => 0, 'excluded' => 0, 'codes' => [],
                ];
            });

        $rows = $rows->concat($legacy)->sortBy([['due_on', 'asc'], ['test_no', 'asc']])->values();
        $truncated = $truncated || $rows->count() > self::LIMIT;
        $rows = $rows->take(self::LIMIT)->values();

        return Inertia::render('Quality/Hardened/DueBoard', [
            'rows' => $rows,
            'truncated' => $truncated,
            'today' => $today->toDateString(),
            'lookaheadDays' => self::LOOKAHEAD_DAYS,
        ]);
    }
}
