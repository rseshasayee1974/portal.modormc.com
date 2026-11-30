<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:02:20 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\ConcreteGrade;
use App\Models\QC\QcNonConformance;
use App\Models\QC\QcSample;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestType;
use App\Services\PlantContextService;
use App\Services\QC\NonConformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Hardened concrete testing – non-conformance register (NCR / CAPA).
 */
class QCNonConformanceController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_NCR';

    private const INVESTIGATION_FAMILIES = ['core', 'rebound', 'upv'];

    public function index(Request $request)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'active', ...QcNonConformance::STATUSES])],
        ]);
        $status = $filters['status'] ?? 'active';

        $ncrs = QcNonConformance::where('plant_id', $plantId)
            ->when($status === 'active', fn ($q) => $q->where('status', '!=', 'closed'))
            ->when(in_array($status, QcNonConformance::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->with(['concreteGrade:id,name', 'customer:id,legal_name', 'test:id,test_no', 'raiser:id,username'])
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'investigating' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(fn (QcNonConformance $n) => [
                'id' => $n->id,
                'ncr_no' => $n->ncr_no,
                'source_type' => $n->source_type,
                'severity' => $n->severity,
                'status' => $n->status,
                'decision' => $n->decision,
                'description' => $n->description,
                'grade' => $n->concreteGrade?->name,
                'customer' => $n->customer?->legal_name,
                'test_no' => $n->test?->test_no,
                'raised_by' => $n->raiser?->username,
                'raised_on' => $n->created_at?->format('Y-m-d'),
                'closed_on' => $n->closed_at?->format('Y-m-d'),
            ]);

        $counts = QcNonConformance::where('plant_id', $plantId)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return Inertia::render('Quality/Hardened/NcrIndex', [
            'ncrs' => $ncrs,
            'status' => $status,
            'counts' => [
                'open' => (int) ($counts['open'] ?? 0),
                'investigating' => (int) ($counts['investigating'] ?? 0),
                'closed' => (int) ($counts['closed'] ?? 0),
            ],
            'grades' => ConcreteGrade::where('plant_id', $plantId)->orderBy('name')->get(['id', 'name']),
            'severities' => QcNonConformance::SEVERITIES,
        ]);
    }

    public function store(Request $request, NonConformanceService $service)
    {
        $this->authorizeModule('create');
        $plantId = app(PlantContextService::class)->requirePlantId();
        $this->normaliseEnums($request, ['severity']);

        $data = $request->validate([
            'severity' => ['required', Rule::in(QcNonConformance::SEVERITIES)],
            'description' => ['required', 'string', 'max:5000'],
            'concrete_grade_id' => ['nullable', 'integer', Rule::exists('mm_concrete_grades', 'id')->where('plant_id', $plantId)->whereNull('deleted_at')],
            'customer_id' => ['nullable', 'integer', Rule::exists('mm_patrons', 'id')->where('plant_id', $plantId)->whereNull('deleted_at')],
        ]);

        $ncr = $service->raiseManual($plantId, $data);

        return redirect()->route('quality.hardened.ncr.show', $ncr)->with('success', "NCR {$ncr->ncr_no} raised.");
    }

    public function show(QcNonConformance $ncr)
    {
        $this->authorizeModule('menu');
        $plantId = $this->assertPlant($ncr);

        $ncr->load([
            'concreteGrade:id,name', 'customer:id,legal_name', 'dispatch:id,dispatch_no', 'raiser:id,username', 'closer:id,username',
            'test:id,sample_id,test_no,age_days,test_type_id', 'test.testType:id,name', 'test.sample:id,sample_no,site_name,structure_element,sample_date',
            'testSet:id,qc_test_id,age_days,age_label,casting_date,testing_date,average_strength,min_strength,target_strength,status,error_reason,ctm_calibration_ref',
            'testSet.specimens:id,qc_test_set_id,specimen_code,identification_mark,weight_kg,load_kn,strength_mpa,failure_type,excluded_from_result,exclusion_reason',
            'conformityGroup.items.testSet.test:id,test_no',
            'investigationSamples' => fn ($q) => $q->orderBy('id'),
            'investigationSamples.tests:id,sample_id,test_no,test_type_id,overall_status,approval_status',
            'investigationSamples.tests.testType:id,name',
        ]);

        $types = QcTestType::where('is_active', true)
            ->where(fn ($q) => $q->where('plant_id', $plantId)->orWhereNull('plant_id'))
            ->orderByRaw('CASE WHEN test_family IN (?, ?, ?) THEN 0 ELSE 1 END', self::INVESTIGATION_FAMILIES)
            ->orderBy('name')
            ->get(['id', 'name', 'test_family']);

        return Inertia::render('Quality/Hardened/NcrShow', [
            'ncr' => [
                'id' => $ncr->id,
                'ncr_no' => $ncr->ncr_no,
                'source_type' => $ncr->source_type,
                'severity' => $ncr->severity,
                'status' => $ncr->status,
                'description' => $ncr->description,
                'root_cause' => $ncr->root_cause,
                'corrective_action' => $ncr->corrective_action,
                'preventive_action' => $ncr->preventive_action,
                'investigation_method' => $ncr->investigation_method,
                'decision' => $ncr->decision,
                'closure_remarks' => $ncr->closure_remarks,
                'grade' => $ncr->concreteGrade?->name,
                'customer' => $ncr->customer?->legal_name,
                'dispatch_no' => $ncr->dispatch?->dispatch_no,
                'raised_by' => $ncr->raiser?->username,
                'raised_at' => $ncr->created_at?->format('Y-m-d H:i'),
                'closed_by' => $ncr->closer?->username,
                'closed_at' => $ncr->closed_at?->format('Y-m-d H:i'),
                'test' => $ncr->test ? [
                    'id' => $ncr->test->id, 'test_no' => $ncr->test->test_no, 'age_days' => $ncr->test->age_days,
                    'type' => $ncr->test->testType?->name, 'sample_no' => $ncr->test->sample?->sample_no,
                    'site' => $ncr->test->sample?->site_name, 'structure_element' => $ncr->test->sample?->structure_element,
                ] : null,
                'set' => $ncr->testSet ? [
                    'age_label' => $ncr->testSet->age_label, 'cast_on' => $ncr->testSet->casting_date?->toDateString(),
                    'tested_on' => $ncr->testSet->testing_date?->toDateString(), 'status' => $ncr->testSet->status,
                    'average' => $ncr->testSet->average_strength !== null ? (float) $ncr->testSet->average_strength : null,
                    'minimum' => $ncr->testSet->min_strength !== null ? (float) $ncr->testSet->min_strength : null,
                    'error_reason' => $ncr->testSet->error_reason, 'ctm_calibration_ref' => $ncr->testSet->ctm_calibration_ref,
                    'specimens' => $ncr->testSet->specimens->map(fn ($s) => [
                        'code' => $s->specimen_code, 'mark' => $s->identification_mark,
                        'load_kn' => $s->load_kn !== null ? (float) $s->load_kn : null,
                        'strength' => $s->strength_mpa !== null ? (float) $s->strength_mpa : null,
                        'failure_type' => $s->failure_type, 'excluded' => (bool) $s->excluded_from_result,
                        'exclusion_reason' => $s->exclusion_reason,
                    ])->values(),
                ] : null,
                'group' => $ncr->conformityGroup ? [
                    'group_no' => $ncr->conformityGroup->group_no, 'status' => $ncr->conformityGroup->status,
                    'mean' => (float) $ncr->conformityGroup->actual_mean_mpa, 'required_mean' => (float) $ncr->conformityGroup->required_mean_mpa,
                    'min' => (float) $ncr->conformityGroup->actual_min_individual_mpa, 'required_min' => (float) $ncr->conformityGroup->required_min_individual_mpa,
                    'items' => $ncr->conformityGroup->items->map(fn ($i) => [
                        'sequence_no' => $i->sequence_no, 'strength' => (float) $i->sample_strength_mpa, 'ok' => (bool) $i->individual_ok,
                        'test_id' => $i->testSet?->test?->id, 'test_no' => $i->testSet?->test?->test_no,
                    ])->values(),
                ] : null,
                'investigation_samples' => $ncr->investigationSamples->map(fn (QcSample $s) => [
                    'id' => $s->id, 'sample_no' => $s->sample_no, 'sample_date' => $s->sample_date?->toDateString(),
                    'structure_element' => $s->structure_element,
                    'tests' => $s->tests->map(fn ($t) => [
                        'id' => $t->id, 'test_no' => $t->test_no, 'type' => $t->testType?->name,
                        'status' => $t->overall_status, 'approval_status' => $t->approval_status,
                    ])->values(),
                ])->values(),
            ],
            'investigationTypes' => $types,
            'investigationMethods' => QcNonConformance::INVESTIGATION_METHODS,
            'decisions' => QcNonConformance::DECISIONS,
            'severities' => QcNonConformance::SEVERITIES,
        ]);
    }

    public function update(Request $request, QcNonConformance $ncr)
    {
        $this->authorizeModule('update');
        $this->assertPlant($ncr);
        $this->assertOpen($ncr);
        $this->normaliseEnums($request, ['severity', 'investigation_method']);

        $data = $request->validate([
            'severity' => ['required', Rule::in(QcNonConformance::SEVERITIES)],
            'description' => ['nullable', 'string', 'max:5000'],
            'root_cause' => ['nullable', 'string', 'max:5000'],
            'corrective_action' => ['nullable', 'string', 'max:5000'],
            'preventive_action' => ['nullable', 'string', 'max:5000'],
            'investigation_method' => ['nullable', Rule::in(QcNonConformance::INVESTIGATION_METHODS)],
        ]);

        $ncr->fill($data + ['updated_by' => auth()->id()]);
        if ($ncr->status === 'open' && ($data['investigation_method'] ?? 'none') !== 'none' && $data['investigation_method'] !== null) {
            $ncr->status = 'investigating';
        }
        $ncr->save();

        return redirect()->back()->with('success', 'NCR updated.');
    }

    public function investigationSample(Request $request, QcNonConformance $ncr)
    {
        $this->authorizeModule('update');
        $plantId = $this->assertPlant($ncr);
        $this->assertOpen($ncr);
        $this->normaliseEnums($request, ['investigation_method']);

        $data = $request->validate([
            'investigation_method' => ['required', Rule::in(array_diff(QcNonConformance::INVESTIGATION_METHODS, ['none']))],
            'sample_date' => ['required', 'date', 'before_or_equal:today'],
            'structure_element' => ['nullable', 'string', 'max:150'],
            'test_type_ids' => ['required', 'array', 'min:1', 'max:10'],
            'test_type_ids.*' => ['integer', 'distinct', Rule::exists('mm_qc_test_types', 'id')->where('is_active', true)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('plant_id', $plantId)->orWhereNull('plant_id'))],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $sample = DB::transaction(function () use ($ncr, $data, $plantId) {
            $ncr->loadMissing('test.sample');
            $origin = $ncr->test?->sample;
            $count = QcSample::withTrashed()->where('non_conformance_id', $ncr->id)->count() + 1;

            $sample = QcSample::create([
                'plant_id' => $plantId,
                'sample_no' => 'INV-'.$ncr->ncr_no.'-'.$count,
                'sample_date' => $data['sample_date'],
                'sample_origin' => 'in_situ',
                'non_conformance_id' => $ncr->id,
                'concrete_grade_id' => $ncr->concrete_grade_id ?? $origin?->concrete_grade_id,
                'mix_design_id' => $origin?->mix_design_id,
                'customer_id' => $ncr->customer_id ?? $origin?->customer_id,
                'dispatch_id' => null,
                'batch_id' => null,
                'site_name' => $origin?->site_name,
                'structure_element' => $data['structure_element'] ?? $origin?->structure_element,
                'source_location' => 'In-situ investigation',
                'specimen_count' => 0,
                'status' => 'pending_test',
                'remarks' => $data['remarks'] ?? "Investigation for {$ncr->ncr_no}",
                'sampled_by' => auth()->id(),
                'created_by' => auth()->id(),
            ]);

            foreach ($data['test_type_ids'] as $typeId) {
                QcTest::create([
                    'plant_id' => $plantId,
                    'sample_id' => $sample->id,
                    'test_type_id' => $typeId,
                    'test_no' => 'TST-INV-'.Str::upper(Str::random(8)),
                    'scheduled_date' => $data['sample_date'],
                    'age_days' => null,
                    'unit' => 'MPa',
                    'overall_status' => 'pending',
                    'approval_status' => 'draft',
                    'remarks' => "Investigation ({$data['investigation_method']}) for {$ncr->ncr_no}",
                    'created_by' => auth()->id(),
                ]);
            }

            $ncr->update([
                'investigation_method' => $data['investigation_method'],
                'status' => 'investigating',
                'updated_by' => auth()->id(),
            ]);

            return $sample;
        });

        return redirect()->back()->with('success', "Investigation sample {$sample->sample_no} created with ".count($data['test_type_ids']).' test(s).');
    }

    public function close(Request $request, QcNonConformance $ncr, NonConformanceService $service)
    {
        $this->authorizeModule('close');
        $this->assertPlant($ncr);
        $this->normaliseEnums($request, ['decision']);

        $data = $request->validate([
            'decision' => ['required', Rule::in(QcNonConformance::DECISIONS)],
            'root_cause' => ['nullable', 'string', 'max:5000'],
            'corrective_action' => ['nullable', 'string', 'max:5000'],
            'preventive_action' => ['nullable', 'string', 'max:5000'],
            'closure_remarks' => ['nullable', 'string', 'max:5000'],
        ]);

        $service->close($ncr, $data);

        return redirect()->back()->with('success', "NCR {$ncr->ncr_no} closed.");
    }

    private function assertPlant(QcNonConformance $ncr): int
    {
        $plantId = app(PlantContextService::class)->requirePlantId();
        abort_unless((int) $ncr->plant_id === $plantId, 404);

        return $plantId;
    }

    private function assertOpen(QcNonConformance $ncr): void
    {
        if ($ncr->isClosed()) {
            throw ValidationException::withMessages(['status' => 'This NCR is closed and can no longer be changed.']);
        }
    }

    /**
     * TitleCaseInputs capitalises free text; restore canonical enum values.
     */
    private function normaliseEnums(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => strtolower(str_replace(' ', '_', trim((string) $request->input($field))))]);
            }
        }
    }
}
