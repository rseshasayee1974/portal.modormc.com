<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:29:09 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcConformityGroup;
use App\Models\QC\QcCuringLog;
use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcNonConformance;
use App\Models\QC\QcTestSpecimen;
use App\Services\QC\EquipmentCalibrationGuard;
use App\Services\QC\SpecimenLifecycleService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Hardened concrete testing reports. Every report returns the same shape so one page and one
 * Excel export serve all of them:
 *   ['key', 'title', 'description', 'columns' => [[key, label, type]], 'rows' => [...], 'chart' => ?array]
 * Column types: text, date, number, status.
 */
class HardenedReportService
{
    public const REPORTS = [
        'fresh_concrete' => 'Fresh concrete checks',
        'cube_register' => 'Cube register',
        'due_overdue' => 'Due & overdue sets',
        'strength_trend' => 'Strength trend (7 vs 28 days)',
        'conformity' => 'IS 456 conformity groups',
        'ncr_register' => 'NCR register',
        'curing_log' => 'Curing log',
        'calibration' => 'Equipment calibration status',
    ];

    private const ROW_LIMIT = 5000;

    public function build(string $report, int $plantId, array $filters = []): array
    {
        if (!isset(self::REPORTS[$report])) {
            throw new InvalidArgumentException("Unknown report {$report}.");
        }
        $from = Carbon::parse($filters['from'] ?? now()->subDays(30))->startOfDay();
        $to = Carbon::parse($filters['to'] ?? now())->endOfDay();
        $gradeId = isset($filters['grade_id']) ? (int) $filters['grade_id'] : null;

        $built = match ($report) {
            'fresh_concrete' => $this->freshConcrete($plantId, $from, $to, $gradeId),
            'cube_register' => $this->cubeRegister($plantId, $from, $to, $gradeId),
            'due_overdue' => $this->dueOverdue($plantId, $gradeId),
            'strength_trend' => $this->strengthTrend($plantId, $from, $to, $gradeId),
            'conformity' => $this->conformity($plantId, $from, $to, $gradeId),
            'ncr_register' => $this->ncrRegister($plantId, $from, $to, $gradeId),
            'curing_log' => $this->curingLog($plantId, $from, $to),
            'calibration' => $this->calibration($plantId),
        };

        return ['key' => $report, 'title' => self::REPORTS[$report]] + $built + ['chart' => null, 'description' => ''];
    }

    private function freshConcrete(int $plantId, Carbon $from, Carbon $to, ?int $gradeId): array
    {
        $checker = app(\App\Services\QC\FreshConcreteCheckService::class);
        $rows = \App\Models\QC\QcSample::query()
            ->where('plant_id', $plantId)
            ->whereBetween('sample_date', [$from, $to])
            ->when($gradeId, fn ($q) => $q->where('concrete_grade_id', $gradeId))
            ->with(['concreteGrade:id,name', 'customer:id,legal_name'])
            ->orderBy('sample_date')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->map(function ($sample) use ($checker) {
                $result = $checker->evaluate($sample);
                $status = collect($result['checks'])->pluck('status', 'key');

                return [
                    'sample_no' => $sample->sample_no,
                    'sampled_on' => $sample->sample_date?->toDateString(),
                    'grade' => $sample->concreteGrade?->name,
                    'customer' => $sample->customer?->legal_name,
                    'site' => $sample->site_name,
                    'point' => $sample->source_location,
                    'slump' => $sample->slump_mm,
                    'specified_slump' => $sample->specified_slump_mm,
                    'slump_check' => $status['slump'],
                    'temp' => $sample->concrete_temp_c,
                    'temp_check' => $status['temperature'],
                    'density' => $sample->fresh_density_kg_m3,
                    'density_check' => $status['density'],
                    'air' => $sample->air_content_pct,
                    'air_check' => $status['air'],
                    'state' => $result['status'],
                ];
            })->values();

        return [
            'description' => 'Fresh concrete readings at sampling (IS 1199) against the limits in config/qc_hardened.php. A reading that was not entered is "not checked".',
            'columns' => [
                ['sample_no', 'Sample', 'text'], ['sampled_on', 'Date', 'date'], ['grade', 'Grade', 'text'], ['customer', 'Customer', 'text'],
                ['site', 'Site', 'text'], ['point', 'Sampling point', 'text'],
                ['slump', 'Slump (mm)', 'number'], ['specified_slump', 'Specified (mm)', 'number'], ['slump_check', 'Slump', 'status'],
                ['temp', 'Temp (°C)', 'number'], ['temp_check', 'Temperature', 'status'],
                ['density', 'Density (kg/m³)', 'number'], ['density_check', 'Density', 'status'],
                ['air', 'Air (%)', 'number'], ['air_check', 'Air', 'status'],
                ['state', 'Overall', 'status'],
            ],
            'rows' => $rows,
        ];
    }

    private function cubeRegister(int $plantId, Carbon $from, Carbon $to, ?int $gradeId): array
    {
        $lifecycle = app(SpecimenLifecycleService::class);
        $rows = QcTestSpecimen::query()
            ->whereNotNull('specimen_code')
            ->whereHas('set', fn ($q) => $q->whereBetween('casting_date', [$from, $to]))
            ->whereHas('test', fn ($q) => $q->where('plant_id', $plantId)
                ->when($gradeId, fn ($q) => $q->whereHas('sample', fn ($s) => $s->where('concrete_grade_id', $gradeId))))
            ->with(['set:id,qc_test_id,age_label,age_days,casting_date,scheduled_testing_date,testing_date,status',
                'test:id,sample_id,test_no,age_days', 'test.sample:id,sample_no,concrete_grade_id,customer_id,site_name,structure_element',
                'test.sample.concreteGrade:id,name', 'test.sample.customer:id,legal_name'])
            ->orderBy('id')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->map(fn (QcTestSpecimen $s) => [
                'code' => $s->specimen_code,
                'sample_no' => $s->test?->sample?->sample_no,
                'test_no' => $s->test?->test_no,
                'grade' => $s->test?->sample?->concreteGrade?->name,
                'customer' => $s->test?->sample?->customer?->legal_name,
                'site' => $s->test?->sample?->site_name,
                'element' => $s->test?->sample?->structure_element,
                'age' => (int) ($s->test?->age_days ?? $s->set?->age_days),
                'cast_on' => $s->set?->casting_date?->toDateString(),
                'due_on' => $s->set?->scheduled_testing_date?->toDateString(),
                'state' => $s->excluded_from_result ? ($s->lifecycle_status ?: 'excluded') : $lifecycle->statusOf($s),
                'tested_on' => $s->tested_at?->toDateString() ?? $s->set?->testing_date?->toDateString(),
                'strength' => $s->excluded_from_result || $s->strength_mpa === null ? null : (float) $s->strength_mpa,
                'note' => $s->exclusion_reason,
            ])->values();

        return [
            'description' => 'Every coded cube cast in the period, with its custody state and result.',
            'columns' => [
                ['code', 'Cube code', 'text'], ['sample_no', 'Sample', 'text'], ['test_no', 'Test', 'text'], ['grade', 'Grade', 'text'],
                ['customer', 'Customer', 'text'], ['site', 'Site', 'text'], ['element', 'Element', 'text'], ['age', 'Age (d)', 'number'],
                ['cast_on', 'Cast', 'date'], ['due_on', 'Due', 'date'], ['state', 'State', 'status'], ['tested_on', 'Tested', 'date'],
                ['strength', 'Strength (MPa)', 'number'], ['note', 'Exclusion reason', 'text'],
            ],
            'rows' => $rows,
        ];
    }

    private function dueOverdue(int $plantId, ?int $gradeId): array
    {
        $today = Carbon::today();
        $rows = DB::table('mm_qc_test_sets as s')
            ->join('mm_qc_tests as t', 't.id', '=', 's.qc_test_id')
            ->join('mm_qc_samples as m', 'm.id', '=', 't.sample_id')
            ->leftJoin('mm_concrete_grades as g', 'g.id', '=', 'm.concrete_grade_id')
            ->leftJoin('mm_patrons as c', 'c.id', '=', 'm.customer_id')
            ->whereNull('s.deleted_at')->whereNull('t.deleted_at')->whereNull('m.deleted_at')
            ->where('t.plant_id', $plantId)->where('s.status', 'pending')->where('t.overall_status', 'pending')
            ->whereNotNull('s.scheduled_testing_date')
            ->whereDate('s.scheduled_testing_date', '<=', $today->copy()->addDays(7)->toDateString())
            ->when($gradeId, fn ($q) => $q->where('m.concrete_grade_id', $gradeId))
            ->orderBy('s.scheduled_testing_date')
            ->limit(self::ROW_LIMIT)
            ->get(['t.test_no', 'm.sample_no', 'g.name as grade', 'c.legal_name as customer', 'm.site_name', 't.age_days', 's.casting_date', 's.scheduled_testing_date'])
            ->map(function ($r) use ($today) {
                $due = Carbon::parse($r->scheduled_testing_date)->startOfDay();
                return [
                    'test_no' => $r->test_no, 'sample_no' => $r->sample_no, 'grade' => $r->grade, 'customer' => $r->customer,
                    'site' => $r->site_name, 'age' => (int) $r->age_days,
                    'cast_on' => $r->casting_date ? Carbon::parse($r->casting_date)->toDateString() : null,
                    'due_on' => $due->toDateString(),
                    'state' => $due->lt($today) ? 'overdue' : ($due->equalTo($today) ? 'due_today' : 'upcoming'),
                    'days_overdue' => $due->lt($today) ? (int) $due->diffInDays($today) : 0,
                ];
            });

        return [
            'description' => 'Pending cube sets overdue, due today or due in the next 7 days (independent of the date range).',
            'columns' => [
                ['test_no', 'Test', 'text'], ['sample_no', 'Sample', 'text'], ['grade', 'Grade', 'text'], ['customer', 'Customer', 'text'],
                ['site', 'Site', 'text'], ['age', 'Age (d)', 'number'], ['cast_on', 'Cast', 'date'], ['due_on', 'Due', 'date'],
                ['state', 'State', 'status'], ['days_overdue', 'Days overdue', 'number'],
            ],
            'rows' => $rows->values(),
        ];
    }

    private function strengthTrend(int $plantId, Carbon $from, Carbon $to, ?int $gradeId): array
    {
        $results = DB::table('mm_qc_test_sets as s')
            ->join('mm_qc_tests as t', 't.id', '=', 's.qc_test_id')
            ->join('mm_qc_samples as m', 'm.id', '=', 't.sample_id')
            ->join('mm_concrete_grades as g', 'g.id', '=', 'm.concrete_grade_id')
            ->whereNull('s.deleted_at')->whereNull('t.deleted_at')->whereNull('m.deleted_at')
            ->where('t.plant_id', $plantId)
            ->whereIn('t.age_days', [7, 28])
            ->whereIn('s.status', ['pass', 'fail'])
            ->whereNotNull('s.average_strength')
            ->whereBetween(DB::raw('COALESCE(s.casting_date, m.sample_date)'), [$from, $to])
            ->when($gradeId, fn ($q) => $q->where('m.concrete_grade_id', $gradeId))
            ->get(['g.id as grade_id', 'g.name as grade', 'g.characteristic_strength_mpa as fck', 't.age_days', 's.average_strength',
                DB::raw('COALESCE(s.casting_date, m.sample_date) as cast_on')]);

        $rows = $results
            ->groupBy(fn ($r) => $r->grade_id.'|'.substr((string) $r->cast_on, 0, 7))
            ->map(function (Collection $items) {
                $first = $items->first();
                $seven = $items->where('age_days', 7)->pluck('average_strength')->map(fn ($v) => (float) $v);
                $twentyEight = $items->where('age_days', 28)->pluck('average_strength')->map(fn ($v) => (float) $v);
                $avg7 = $seven->isNotEmpty() ? round($seven->avg(), 2) : null;
                $avg28 = $twentyEight->isNotEmpty() ? round($twentyEight->avg(), 2) : null;

                return [
                    'grade' => $first->grade,
                    'month' => substr((string) $first->cast_on, 0, 7),
                    'fck' => $first->fck !== null ? (float) $first->fck : null,
                    'n7' => $seven->count(), 'avg7' => $avg7,
                    'n28' => $twentyEight->count(), 'avg28' => $avg28,
                    'ratio' => $avg7 && $avg28 ? round($avg7 / $avg28 * 100, 1) : null,
                    'pct_fck' => $avg28 && $first->fck ? round($avg28 / (float) $first->fck * 100, 1) : null,
                ];
            })
            ->sortBy([['grade', 'asc'], ['month', 'asc']])
            ->values();

        // Chart only for a single grade: two series (7-day and 28-day monthly averages).
        $chart = null;
        if ($gradeId && $rows->isNotEmpty()) {
            $chart = [
                'categories' => $rows->pluck('month')->values(),
                'series' => [
                    ['name' => '7-day average', 'data' => $rows->pluck('avg7')->values()],
                    ['name' => '28-day average', 'data' => $rows->pluck('avg28')->values()],
                ],
                'reference' => $rows->first()['fck'] ? ['label' => 'fck', 'value' => $rows->first()['fck']] : null,
                'unit' => 'MPa',
            ];
        }

        return [
            'description' => 'Monthly average set strength per grade by casting month; 7-day as % of 28-day and 28-day as % of fck.',
            'columns' => [
                ['grade', 'Grade', 'text'], ['month', 'Month', 'text'], ['fck', 'fck (MPa)', 'number'],
                ['n7', '7-day sets', 'number'], ['avg7', '7-day avg (MPa)', 'number'],
                ['n28', '28-day sets', 'number'], ['avg28', '28-day avg (MPa)', 'number'],
                ['ratio', '7/28 (%)', 'number'], ['pct_fck', '28-day % of fck', 'number'],
            ],
            'rows' => $rows,
            'chart' => $chart,
        ];
    }

    private function conformity(int $plantId, Carbon $from, Carbon $to, ?int $gradeId): array
    {
        $rows = QcConformityGroup::where('plant_id', $plantId)
            ->when($gradeId, fn ($q) => $q->where('concrete_grade_id', $gradeId))
            ->where(fn ($q) => $q->whereBetween('evaluated_at', [$from, $to])->orWhere('status', 'open'))
            ->with('concreteGrade:id,name')
            ->orderBy('concrete_grade_id')->orderBy('group_no')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->map(fn (QcConformityGroup $g) => [
                'grade' => $g->concreteGrade?->name, 'group_no' => $g->group_no, 'state' => $g->status,
                'mean' => $g->actual_mean_mpa !== null ? (float) $g->actual_mean_mpa : null,
                'required_mean' => $g->required_mean_mpa !== null ? (float) $g->required_mean_mpa : null,
                'min' => $g->actual_min_individual_mpa !== null ? (float) $g->actual_min_individual_mpa : null,
                'required_min' => $g->required_min_individual_mpa !== null ? (float) $g->required_min_individual_mpa : null,
                'sd' => $g->sd_used_mpa !== null ? (float) $g->sd_used_mpa : null,
                'sd_source' => $g->sd_source, 'evaluated_on' => $g->evaluated_at?->toDateString(),
            ])->values();

        return [
            'description' => 'IS 456 Table 11 groups evaluated in the period, plus open groups still collecting results.',
            'columns' => [
                ['grade', 'Grade', 'text'], ['group_no', 'Group', 'number'], ['state', 'Result', 'status'],
                ['mean', 'Mean (MPa)', 'number'], ['required_mean', 'Required mean', 'number'],
                ['min', 'Lowest (MPa)', 'number'], ['required_min', 'Required minimum', 'number'],
                ['sd', 'SD (MPa)', 'number'], ['sd_source', 'SD source', 'text'], ['evaluated_on', 'Evaluated', 'date'],
            ],
            'rows' => $rows,
        ];
    }

    private function ncrRegister(int $plantId, Carbon $from, Carbon $to, ?int $gradeId): array
    {
        $rows = QcNonConformance::where('plant_id', $plantId)
            ->whereBetween('created_at', [$from, $to])
            ->when($gradeId, fn ($q) => $q->where('concrete_grade_id', $gradeId))
            ->with(['concreteGrade:id,name', 'customer:id,legal_name', 'test:id,test_no'])
            ->orderBy('id')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->map(fn (QcNonConformance $n) => [
                'ncr_no' => $n->ncr_no, 'source' => str_replace('_', ' ', $n->source_type), 'severity' => $n->severity,
                'state' => $n->status, 'decision' => $n->decision ? str_replace('_', ' ', $n->decision) : null,
                'grade' => $n->concreteGrade?->name, 'customer' => $n->customer?->legal_name, 'test_no' => $n->test?->test_no,
                'raised_on' => $n->created_at?->toDateString(), 'closed_on' => $n->closed_at?->toDateString(),
                'days_open' => (int) $n->created_at?->copy()->startOfDay()->diffInDays(($n->closed_at ?? now())->copy()->startOfDay()),
                'description' => $n->description,
            ])->values();

        return [
            'description' => 'Non-conformance reports raised in the period.',
            'columns' => [
                ['ncr_no', 'NCR', 'text'], ['source', 'Source', 'text'], ['severity', 'Severity', 'status'], ['state', 'Status', 'status'],
                ['decision', 'Decision', 'text'], ['grade', 'Grade', 'text'], ['customer', 'Customer', 'text'], ['test_no', 'Test', 'text'],
                ['raised_on', 'Raised', 'date'], ['closed_on', 'Closed', 'date'], ['days_open', 'Days open', 'number'], ['description', 'Description', 'text'],
            ],
            'rows' => $rows,
        ];
    }

    private function curingLog(int $plantId, Carbon $from, Carbon $to): array
    {
        $rows = QcCuringLog::where('plant_id', $plantId)
            ->whereBetween('logged_at', [$from, $to])
            ->with(['tank:id,code,name', 'logger:id,username'])
            ->orderBy('logged_at')
            ->limit(self::ROW_LIMIT)
            ->get()
            ->map(fn (QcCuringLog $l) => [
                'tank' => $l->tank ? $l->tank->code.' · '.$l->tank->name : null,
                'logged_at' => $l->logged_at->format('Y-m-d H:i'),
                'temp' => (float) $l->water_temp_c,
                'state' => $l->within_range ? 'in_range' : 'out_of_range',
                'by' => $l->logger?->username, 'remarks' => $l->remarks,
            ])->values();

        return [
            'description' => 'Curing tank water temperature readings in the period.',
            'columns' => [
                ['tank', 'Tank', 'text'], ['logged_at', 'Time', 'text'], ['temp', 'Temperature (°C)', 'number'],
                ['state', 'Status', 'status'], ['by', 'By', 'text'], ['remarks', 'Remarks', 'text'],
            ],
            'rows' => $rows,
        ];
    }

    private function calibration(int $plantId): array
    {
        $guard = app(EquipmentCalibrationGuard::class);
        $rows = QcLabEquipment::where('plant_id', $plantId)
            ->with('calibrations')
            ->orderBy('equipment_type')->orderBy('code')
            ->get()
            ->map(function (QcLabEquipment $e) use ($guard) {
                $current = $e->validCalibrationOn();
                $latest = $e->calibrations->first();

                return [
                    'code' => $e->code, 'name' => $e->name, 'type' => $e->equipment_type,
                    'active' => $e->is_active ? 'Yes' : 'No',
                    'state' => $guard->status($e),
                    'valid_until' => ($current ?? $latest)?->valid_until?->toDateString(),
                    'certificate_no' => ($current ?? $latest)?->certificate_no,
                    'agency' => ($current ?? $latest)?->agency,
                ];
            })->values();

        return [
            'description' => 'Current calibration state of every lab instrument (independent of the date range).',
            'columns' => [
                ['code', 'Code', 'text'], ['name', 'Name', 'text'], ['type', 'Type', 'text'], ['active', 'Active', 'text'],
                ['state', 'Calibration', 'status'], ['valid_until', 'Valid until', 'date'],
                ['certificate_no', 'Certificate', 'text'], ['agency', 'Agency', 'text'],
            ],
            'rows' => $rows,
        ];
    }
}
