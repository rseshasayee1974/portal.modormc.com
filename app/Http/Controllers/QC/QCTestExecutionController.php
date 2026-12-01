<?php

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Models\QC\QcTest;
use App\Models\QC\QcSample;
use App\Models\QC\QcTestType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use App\Models\QC\QcTestMeasurement;
use App\Models\QC\QcTestResult;
use App\Models\QC\QcTestParameter;
use App\Models\Image;
use App\Services\QC\FormulaEngine;
use App\Services\PlantContextService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class QCTestExecutionController extends Controller
{
    use AuthorizesModule;
    protected string $module = 'QC_TEST';

    protected FormulaEngine $formulaEngine;

    public function __construct(FormulaEngine $formulaEngine)
    {
        $this->formulaEngine = $formulaEngine;
    }

    public function index(Request $request)
    {
        $this->authorizeModule('menu');

        $ctx = app(PlantContextService::class);
        $plantId = $ctx->plantId();

        $query = QcTest::with([
            'plant',
            'sample.material',
            'sample.supplier',
            'sample.customer',
            'sample.concreteGrade',
            'sample.dispatch.truck',
            'testType.parameters',
            'measurements',
            'tester',
            'reviewer',
            'results.parameter',
            'photos'
        ]);

        if ($plantId) {
            $query->where('plant_id', $plantId);
        }

        $activeStatus = $request->status ?? 'all';
        if ($activeStatus !== 'all') {
            if ($activeStatus === 'pending') {
                $query->where('overall_status', 'pending');
            } elseif ($activeStatus === 'pass') {
                $query->whereIn('overall_status', ['pass', 'hold']);
            } elseif ($activeStatus === 'fail') {
                $query->whereIn('overall_status', ['fail', 'retest']);
            } else {
                $query->where('overall_status', $activeStatus);
            }
        }

        if ($request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('test_no', 'like', "%{$search}%")
                  ->orWhereHas('sample', fn($s) => $s->where('sample_no', 'like', "%{$search}%"))
                  ->orWhereHas('sample.concreteGrade', fn($g) => $g->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('testType', fn($t) => $t->where('name', 'like', "%{$search}%"));
            });
        }

        $tests = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();
        
        $testTypesQuery = \App\Models\QC\QcTestType::query();
        if ($plantId) {
            $testTypesQuery->where(function ($q) use ($plantId) {
                $q->where('plant_id', $plantId)
                  ->orWhereNull('plant_id');
            });
        }
        $testTypes = $testTypesQuery->get(['id', 'code', 'name']);

        $statusCountsQuery = QcTest::query();
        if ($plantId) {
            $statusCountsQuery->where('plant_id', $plantId);
        }

        return Inertia::render('Quality/Tests/Index', [
            'tests' => $tests,
            'testTypes' => $testTypes,
            'filters' => [
                'search' => $request->search ?? '',
                'status' => $activeStatus,
            ],
            'statusCounts' => [
                'all' => (clone $statusCountsQuery)->count(),
                'pending' => (clone $statusCountsQuery)->where('overall_status', 'pending')->count(),
                'pass' => (clone $statusCountsQuery)->whereIn('overall_status', ['pass', 'hold'])->count(),
                'fail' => (clone $statusCountsQuery)->whereIn('overall_status', ['fail', 'retest'])->count(),
            ]
        ]);
    }

    public function pending(Request $request)
    {
        $this->authorizeModule('menu');
        return redirect()->route('quality.tests.index', ['status' => 'pending']);
    }

    public function completed(Request $request)
    {
        $this->authorizeModule('menu');
        return redirect()->route('quality.tests.index', ['status' => 'pass']);
    }

    public function failed(Request $request)
    {
        $this->authorizeModule('menu');
        return redirect()->route('quality.tests.index', ['status' => 'fail']);
    }

    public function store(Request $request)
    {
        $this->authorizeModule('create');
        $plantId = app(PlantContextService::class)->requirePlantId();
        $data = $request->validate([
            'sample_id' => ['required', 'integer', Rule::exists('mm_qc_samples', 'id')->where('plant_id', $plantId)->whereNull('deleted_at')],
            'test_type_id' => ['required', 'integer', Rule::exists('mm_qc_test_types', 'id')->where('is_active', true)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('plant_id', $plantId)->orWhereNull('plant_id'))],
            'age_days' => ['required_without:schedule_milestones', 'prohibits:schedule_milestones', 'integer', 'between:1,36500'],
            'schedule_milestones' => 'required_without:age_days|array|min:1|max:100',
            'schedule_milestones.*' => ['required', 'integer', 'distinct', 'between:1,36500'],
            'remarks' => 'nullable|string|max:10000',
        ]);

        return DB::transaction(function () use ($data, $plantId) {
            $sample = QcSample::where('plant_id', $plantId)->lockForUpdate()->findOrFail($data['sample_id']);
            if ((int) $sample->batch?->status === 5 || $sample->dispatch?->dispatch_status === 'Cancelled') {
                throw ValidationException::withMessages(['sample_id' => 'Cancelled production cannot be scheduled for testing.']);
            }
            $ages = $data['schedule_milestones'] ?? [(int) $data['age_days']];
            sort($ages);
            if ($sample->tests()->where('test_type_id', $data['test_type_id'])->whereIn('age_days', $ages)->exists()) {
                throw ValidationException::withMessages([isset($data['schedule_milestones']) ? 'schedule_milestones' : 'age_days' => 'A test already exists at one of the selected ages. Select only new ages or open the existing test.']);
            }
            $type = QcTestType::with('parameters')->findOrFail($data['test_type_id']);
            $configuredAges = $type->parameters->map(fn ($parameter) => $parameter->testAgeDays())->filter()->unique()->values()->all();
            if ($configuredAges && array_diff($ages, $configuredAges)) {
                throw ValidationException::withMessages(['schedule_milestones' => 'Select ages configured in the selected test type parameters.']);
            }
            $firstTest = null;
            foreach ($ages as $age) {
                $parameter = $type->parameters->first(fn ($p) => $p->testAgeDays() === (int) $age);
                $fck = preg_match('/(\d+)/', $sample->concreteGrade?->name ?? '', $matches) ? (float) $matches[1] : 25.0;
                $target = $age <= 7 ? 0.70 : ($age <= 14 ? 0.90 : 1.00);
                $minimum = $age <= 7 ? 0.65 : ($age <= 14 ? 0.85 : 0.95);
                $test = $sample->tests()->create([
                    'plant_id' => $plantId, 'test_type_id' => $type->id,
                    'test_no' => 'TST-'.Str::ulid().'-'.$age.'D',
                    'scheduled_date' => $sample->scheduledTestDate($age),
                    'age_days' => $age, 'test_date' => null, 'tested_by' => null,
                    'target_strength' => $parameter?->target_value ?? round($fck * $target, 2),
                    'min_strength' => $parameter?->min_value ?? round($fck * $minimum, 2),
                    'unit' => $parameter?->unit ?: 'MPa', 'overall_status' => 'pending',
                    'approval_status' => 'draft', 'remarks' => $data['remarks'] ?? null, 'created_by' => auth()->id(),
                ]);
                $firstTest ??= $test;
            }
            $sample->update(['status' => 'pending_test']);
            // Hardened testing: register cubes for the newly scheduled ages.
            app(\App\Services\QC\SpecimenCastingService::class)->castSample($sample);
            return redirect()->route('quality.tests.execute', $firstTest);
        });
    }

    private function authorizeTest(QcTest $test, string $action): void
    {
        $this->authorizeModule($action);
        $plantId = app(PlantContextService::class)->requirePlantId();
        abort_unless((int) $test->plant_id === $plantId && $test->sample()->where('plant_id', $plantId)->exists(), 404);
    }

    public function executeForm(Request $request, QcTest $test)
    {
        $this->authorizeTest($test, 'menu');
        $test->load([
            'plant',
            'sample.material',
            'sample.supplier',
            'sample.customer',
            'sample.concreteGrade',
            'sample.dispatch.truck',
            'sample.dispatch.salesOrder.customer',
            'config.standard',
            'config.milestones',
            'testType.parameters.unitRef',
            'sets.specimens',
            'measurements',
            'results.parameter',
            'photos',
            'tester',
            'reviewer'
        ]);

        $cubeCalculator = app(\App\Services\QC\ConcreteCubeCalculator::class);
        $isConcrete = $cubeCalculator->supports($test);

        if ($isConcrete && $test->sets->isEmpty()) {
            $test->ensureSetsAndSpecimensInitialized();
            $test->load('sets.specimens');
        }

        $mergedRules = [];
        if ($test->testType && $test->testType->parameters) {
            foreach ($test->testType->parameters as $param) {
                if ($param->hasAcceptanceRule()) {
                    $mergedRules[] = [
                        'id' => $param->id,
                        'test_type_id' => $test->test_type_id,
                        'parameter_id' => $param->id,
                        'material_id' => null,
                        'rule_type' => $param->rule_type,
                        'min_value' => $param->min_value,
                        'max_value' => $param->max_value,
                        'target_value' => $param->target_value,
                        'tolerance' => $param->tolerance,
                        'unit' => $param->unit,
                        'standard_reference' => $param->standard_reference,
                        'is_active' => true,
                    ];
                }
            }
        }

        return Inertia::render('Quality/Tests/Execute', [
            'variationLimitPercent' => app(\App\Services\QC\ConcreteCubeCalculator::class)->variationLimitPercent(),
            'readOnly' => $request->boolean('view'),
            'test' => $test,
            'rules' => $mergedRules,
            'pendingMaterialTests' => $test->sample?->material_id && !$test->age_days
                ? $test->sample->tests()->where('id', '!=', $test->id)->whereNull('evaluated_at')
                    ->with('testType:id,name')->orderBy('id')->get(['id', 'test_type_id', 'test_no'])
                : [],
            'isConcreteCubeTest' => $isConcrete,
            'cubeDimensions' => $isConcrete ? $cubeCalculator->dimensions($test) : null,
            // Hardened testing: testing machines and the permitted age window.
            'ctmOptions' => $isConcrete ? $this->ctmOptions((int) $test->plant_id) : [],
            'ageWindowHours' => $isConcrete && $test->age_days
                ? (config('qc_hardened.age_tolerance_hours')[(int) $test->age_days] ?? null)
                : null,
        ]);
    }

    /**
     * Active compression testing machines of the plant with their calibration state for today.
     */
    private function ctmOptions(int $plantId): array
    {
        $guard = app(\App\Services\QC\EquipmentCalibrationGuard::class);

        return \App\Models\QC\QcLabEquipment::where('plant_id', $plantId)
            ->ofType(\App\Models\QC\QcLabEquipment::TYPE_CTM)
            ->active()
            ->orderBy('code')
            ->get()
            ->map(function ($machine) use ($guard) {
                $calibration = $machine->validCalibrationOn();

                return [
                    'id' => $machine->id,
                    'label' => $machine->code.' · '.$machine->name,
                    'status' => $guard->status($machine),
                    'valid_until' => $calibration?->valid_until?->toDateString(),
                ];
            })
            ->values()
            ->all();
    }

    public function destroy(QcTest $test)
    {
        $this->authorizeTest($test, 'delete');

        DB::transaction(function () use ($test) {
            $sample = $test->sample;
            $test->delete();
            // Hardened testing: a withdrawn acceptance-age result changes the conformity groups.
            if ($sample?->concrete_grade_id) {
                $conformity = app(\App\Services\QC\ConformityEvaluationService::class);
                $plantId = (int) $test->plant_id;
                $gradeId = (int) $sample->concrete_grade_id;
                DB::afterCommit(fn () => $conformity->rebuild($plantId, $gradeId));
            }
            $sample->update(['status' => $sample->tests()->whereIn('overall_status', ['pending', 'retest'])->exists()
                ? 'pending_test' : ($sample->tests()->exists() ? 'completed' : 'pending_test')]);
        });

        return redirect()->route('quality.samples.index')->with('success', 'Test deleted. The sample has been retained.');
    }

    public function submitExecution(Request $request, QcTest $test)
    {
        $this->authorizeTest($test, 'edit');
        if ($request->filled('concrete_specimens') || $request->filled('sets')) {
            abort_unless(app(\App\Services\QC\ConcreteCubeCalculator::class)->supports($test), 422, 'Use the configured execution form for this test type.');
        }
        if ($request->has('sets') && !empty($request->sets)) {
            $validated = $request->validate([
                'test_date' => 'nullable|date',
                'remarks' => 'nullable|string',
                'sets' => 'required|array',
                'sets.*.id' => ['required', 'distinct', Rule::exists('mm_qc_test_sets', 'id')->where('qc_test_id', $test->id)->whereNull('deleted_at')],
                'sets.*.casting_date' => 'nullable|date',
                'sets.*.place_of_casting' => 'nullable|string|max:150',
                'sets.*.testing_date' => 'nullable|date',
                'sets.*.age_days' => 'nullable|integer',
                'sets.*.client_sign_name' => 'nullable|string|max:150',
                'sets.*.qc_sign_name' => 'nullable|string|max:150',
                'sets.*.ctm_equipment_id' => 'nullable|integer',
                'sets.*.specimens' => 'nullable|array',
                'sets.*.specimens.*.id' => 'required|exists:mm_qc_test_specimens,id',
                'sets.*.specimens.*.identification_mark' => 'nullable|string|max:100',
                'sets.*.specimens.*.weight_kg' => 'nullable|numeric|min:0.01',
                'sets.*.specimens.*.load_kn' => 'nullable|numeric|min:0.01',
                'sets.*.specimens.*.failure_type' => 'nullable|string|max:50',
                'photos.*' => 'nullable|image|max:10240',
            ]);

            app(\App\Services\QC\QcSetExecutionService::class)->processExecution($test, $validated);

            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photo) {
                    $path = $photo->store('qc_tests', 'public');
                    Image::create([
                        'category' => 'QC_TEST',
                        'ref_no' => $test->id,
                        'image_path' => $path,
                        'image_name' => $photo->getClientOriginalName(),
                        'plant_id' => $test->plant_id,
                        'created_by' => auth()->id(),
                    ]);
                }
            }

            // Update sample status
            $pendingRemaining = QcTest::where('sample_id', $test->sample_id)
                ->where('id', '!=', $test->id)
                ->where('overall_status', 'pending')
                ->count();

            if ($test->sample) {
                $test->sample->status = $pendingRemaining === 0 && $test->overall_status !== 'pending' ? 'completed' : 'testing';
                $test->sample->save();
            }

            return redirect()->route('quality.tests.index', ['status' => 'all'])->with('success', "Test {$test->test_no} executed and evaluated successfully.");
        }

        if ($request->has('overall_status')) {
            $rawStatus = strtolower(trim((string) $request->input('overall_status')));
            $normalizedStatus = match ($rawStatus) {
                'pass', 'passed', 'pass/compliant' => 'pass',
                'fail', 'failed', 'non-compliant' => 'fail',
                'hold' => 'hold',
                'retest' => 'retest',
                default => 'pending',
            };
            $request->merge(['overall_status' => $normalizedStatus]);
        }

        $validated = $request->validate([
            'test_date' => 'required|date',
            'measurements' => 'nullable|array',
            'measurements.*.parameter_id' => 'nullable|exists:mm_qc_test_parameters,id',
            'measurements.*.value_numeric' => 'nullable|numeric',
            'measurements.*.row_index' => 'nullable|integer',
            'measurements.*.value_text' => 'nullable|string|max:255',
            'remarks' => 'nullable|string',
            'photos.*' => 'nullable|image|max:10240',
            'concrete_specimens' => 'nullable|array|min:1|max:30',
            'concrete_specimens.*.ident_mark' => 'nullable|string|max:100',
            // Values may be left empty only for cubes excluded as damaged / discarded (checked below).
            'concrete_specimens.*.weight_kg' => 'nullable|numeric|min:0.01',
            'concrete_specimens.*.load_kn' => 'nullable|numeric|min:0.01',
            'concrete_specimens.*.failure_type' => 'nullable|string|max:50',
            'concrete_specimens.*.measured_length_mm' => 'nullable|numeric|between:10,1000',
            'concrete_specimens.*.measured_width_mm' => 'nullable|numeric|between:10,1000',
            'concrete_specimens.*.measured_height_mm' => 'nullable|numeric|between:10,1000',
            'ctm_equipment_id' => 'nullable|integer',
            'avg_strength' => 'nullable|numeric',
            'overall_status' => 'nullable|string|in:pass,fail,pending,hold,retest,Pass,Fail,Pending,Hold,Retest,PASS,FAIL,PENDING,HOLD,RETEST',
        ]);

        return DB::transaction(function () use ($validated, $test, $request) {
            $sample = QcSample::lockForUpdate()->findOrFail($test->sample_id);
            $test->fill(['approval_status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null]);
            $test->test_date = $validated['test_date'];
            $test->remarks = $validated['remarks'] ?? null;
            $test->tested_by = auth()->id() ?: 1;
            $test->overall_status = 'pending';

            // Delete old measurements and results for recalculation
            QcTestMeasurement::where('qc_test_id', $test->id)->delete();
            QcTestResult::where('qc_test_id', $test->id)->delete();

            // Check if this is a concrete specimen test
            if (!empty($validated['concrete_specimens'])) {
                $specimens = $validated['concrete_specimens'];
                $calculator = app(\App\Services\QC\ConcreteCubeCalculator::class);
                $dimensions = $calculator->dimensions($test);
                $calculator->snapshot($test, $dimensions);
                $castingDate = $test->sample->sample_date->copy()->startOfDay();
                $testingDate = \Carbon\Carbon::parse($validated['test_date'])->startOfDay();
                if ($testingDate->lt($castingDate)) {
                    throw ValidationException::withMessages(['test_date' => 'Testing date cannot be before casting date.']);
                }

                // Hardened testing: cubes marked damaged / discarded on the curing board (rows by position).
                $existingSet = $test->sets()->where('set_number', 1)->with('specimens')->first();
                $storedByIndex = $existingSet ? $existingSet->specimens->keyBy('set_specimen_index') : collect();
                $isExcluded = fn (int $idx) => (bool) $storedByIndex->get($idx + 1)?->excluded_from_result;
                foreach ($specimens as $idx => $spec) {
                    if (!$isExcluded($idx) && !(($spec['weight_kg'] ?? null) > 0 && ($spec['load_kn'] ?? null) > 0)) {
                        throw ValidationException::withMessages([
                            "concrete_specimens.{$idx}.load_kn" => 'Enter weight in kg and failure load in kN for every specimen that is not excluded.',
                        ]);
                    }
                }

                // Hardened testing: the testing machine, when chosen, must be calibrated on the testing date.
                $ctmEquipment = null;
                $ctmCalibration = null;
                if (!empty($validated['ctm_equipment_id'])) {
                    $ctmEquipment = \App\Models\QC\QcLabEquipment::find($validated['ctm_equipment_id']);
                    if (!$ctmEquipment) {
                        throw ValidationException::withMessages(['ctm_equipment_id' => 'Select a valid compression testing machine.']);
                    }
                    $ctmCalibration = app(\App\Services\QC\EquipmentCalibrationGuard::class)->assertUsable(
                        $ctmEquipment, $testingDate, \App\Models\QC\QcLabEquipment::TYPE_CTM, (int) $test->plant_id
                    );
                }

                // Locate or create the concrete test parameter
                $ageLabel = $test->age_days ? "{$test->age_days} Days Compressive Strength" : "Compressive Strength";
                $param = null;
                if ($test->testType) {
                    $param = $test->testType->parameters()
                        ->where(function ($q) use ($test) {
                            if ($test->age_days) {
                                $q->where('default_value', $test->age_days)
                                  ->orWhere('name', 'like', "%{$test->age_days}%");
                            }
                        })
                        ->first();

                    if (!$param) {
                        $param = $test->testType->parameters()->first();
                    }

                    if (!$param) {
                        $param = $test->testType->parameters()->create([
                            'name' => $ageLabel,
                            'code' => strtoupper(\Illuminate\Support\Str::slug($test->testType->code . '_' . $ageLabel, '_')),
                            'data_type' => 'numeric',
                            'unit' => $test->unit ?: 'MPa',
                            'default_value' => $test->age_days,
                            'target_value' => $test->target_strength,
                            'min_value' => $test->min_strength,
                            'rule_type' => QcTestParameter::RULE_TYPE_GREATER_THAN_OR_EQUAL,
                            'display_order' => 1,
                            'is_required' => true,
                            'is_active' => true,
                            'created_by' => auth()->id(),
                        ]);
                    }
                }

                $strengthValues = [];
                foreach ($specimens as $idx => $spec) {
                    $calculated = $calculator->observation($spec, $dimensions);
                    $strength = $calculated['strength_mpa'];
                    $excluded = $isExcluded($idx);
                    if ($strength !== null && !$excluded) {
                        $strengthValues[] = $strength;
                    }

                    $meta = [
                        'ident_mark' => $spec['ident_mark'] ?? ('Specimen #' . ($idx + 1)),
                        'weight_kg' => $calculated['weight_kg'] !== null ? number_format($calculated['weight_kg'], 2, '.', '') : null,
                        'load_kn' => $calculated['load_kn'] !== null ? number_format($calculated['load_kn'], 2, '.', '') : null,
                        'density' => $calculated['density_kg_m3'] !== null ? number_format($calculated['density_kg_m3'], 2, '.', '') : null,
                        'failure_type' => $spec['failure_type'] ?? 'Normal',
                        'strength_mpa' => $strength !== null ? number_format($strength, 2, '.', '') : null,
                    ];
                    if ($excluded) {
                        $meta['excluded'] = true;
                        $strength = null;
                    }

                    QcTestMeasurement::create([
                        'qc_test_id' => $test->id,
                        'parameter_id' => $param ? $param->id : null,
                        'value_numeric' => $strength,
                        'value_text' => json_encode($meta, JSON_THROW_ON_ERROR),
                        'is_calculated' => false,
                        'row_index' => $idx,
                    ]);
                }

                $avgStrength = !empty($strengthValues) ? (array_sum($strengthValues) / count($strengthValues)) : (float)($validated['avg_strength'] ?? 0);

                // Evaluation against target / minimum strength
                $isPass = true;
                if ($test->min_strength !== null && $test->min_strength > 0) {
                    $isPass = ($avgStrength >= (float)$test->min_strength);
                } elseif ($test->target_strength !== null && $test->target_strength > 0) {
                    $isPass = ($avgStrength >= (float)$test->target_strength);
                }

                $hasOutlier = $calculator->hasOutlier($strengthValues);

                $overallStatus = $hasOutlier ? 'retest' : ($isPass ? 'pass' : 'fail');
                $status = $hasOutlier ? 'NONE' : ($isPass ? 'PASS' : 'FAIL');
                $setStatus = $overallStatus;

                // Hardened testing: too few valid cubes after exclusions -> set incomplete, test retest.
                $excludedCount = collect(array_keys($specimens))->filter($isExcluded)->count();
                $minValid = min((int) config('qc_hardened.conformity.min_valid_specimens', 2), count($specimens));
                if ($excludedCount > 0 && count($strengthValues) < max(1, $minValid)) {
                    $overallStatus = 'retest';
                    $status = 'NONE';
                    $setStatus = 'incomplete';
                    $avgStrength = 0;
                }

                $set = $test->sets()->firstOrCreate(['set_number' => 1], ['status' => 'pending']);
                $set->fill([
                    'casting_date' => $castingDate, 'testing_date' => $testingDate,
                    'place_of_casting' => $test->sample->source_location,
                    'age_days' => (int) $castingDate->diffInDays($testingDate),
                    'average_strength' => $setStatus === 'incomplete' ? null : round($avgStrength, 2), 'status' => $setStatus,
                    'error_reason' => $setStatus === 'incomplete'
                        ? 'Only '.count($strengthValues)." valid specimen(s) remain after damaged or discarded cubes; at least {$minValid} are required."
                        : ($hasOutlier ? "Specimen strength differs from the set average by more than {$calculator->variationLimitPercent()}%." : null),
                    'target_strength' => $test->target_strength, 'min_strength' => $test->min_strength,
                ]);
                if ($ctmEquipment) {
                    $set->ctm_equipment_id = $ctmEquipment->id;
                    $set->ctm_calibration_ref = $ctmCalibration->reference();
                }
                $set->criteria_snapshot = [
                    'specimens_count' => count($specimens), 'excluded_specimens' => $excludedCount,
                    'avg_strength' => $set->average_strength, 'has_outlier' => $hasOutlier,
                    'min_valid_specimens' => $minValid, 'variation_limit_percent' => $calculator->variationLimitPercent(),
                    'min_strength' => $test->min_strength ?? $test->target_strength,
                    'ctm_calibration' => $set->ctm_calibration_ref,
                    'standard_reference' => $test->testType?->standard_reference ?: 'IS 516 / IS 456',
                ];
                $set->save();
                app(\App\Services\QC\ConformityEvaluationService::class)->queueForSet($set);
                app(\App\Services\QC\NonConformanceService::class)->queueForSet($set);
                $lifecycle = app(\App\Services\QC\SpecimenLifecycleService::class);
                foreach ($specimens as $idx => $spec) {
                    if ($isExcluded($idx)) {
                        // Damaged / discarded cubes keep their custody record untouched.
                        continue;
                    }
                    $specimen = $set->specimens()->updateOrCreate(['set_specimen_index' => $idx + 1], [
                        ...$calculator->observation($spec, $dimensions),
                        'qc_test_id' => $test->id, 'specimen_index' => $idx + 1,
                        'identification_mark' => $spec['ident_mark'] ?? (string) ($idx + 1),
                        'failure_type' => $spec['failure_type'] ?? 'Normal', 'status' => 'completed',
                    ]);
                    $lifecycle->markTested($specimen, $testingDate, $ctmEquipment?->name ?? $set->ctmEquipment?->name);
                }
                // Coded (registered) cubes carry custody history and are never deleted from here.
                $set->specimens()->where('set_specimen_index', '>', count($specimens))->whereNull('specimen_code')->delete();

                if ($param) {
                    QcTestResult::create([
                        'qc_test_id' => $test->id,
                        'parameter_id' => $param->id,
                        'final_value' => round($avgStrength, 2),
                        'final_text' => round($avgStrength, 2) . ' ' . ($test->unit ?: 'MPa'),
                        'status' => $status,
                        'criteria_snapshot' => [
                            'age_days' => $test->age_days,
                            'target_strength' => $test->target_strength,
                            'min_strength' => $test->min_strength,
                            'unit' => $test->unit ?: 'MPa',
                            'specimens_count' => count($specimens),
                            'excluded_specimens' => $excludedCount,
                            'ctm_calibration' => $set->ctm_calibration_ref,
                            'avg_strength' => round($avgStrength, 2),
                            'has_outlier' => $hasOutlier,
                            'variation_limit_percent' => $calculator->variationLimitPercent(),
                            'standard_reference' => $test->testType?->standard_reference ?: 'IS 516 / IS 456',
                        ],
                    ]);
                }

                $test->overall_status = $overallStatus;
                $test->evaluated_at = now();
                $test->save();

                // Save photos
                if ($request->hasFile('photos')) {
                    foreach ($request->file('photos') as $photo) {
                        $path = $photo->store('qc_tests', 'public');
                        Image::create([
                            'category' => 'QC_TEST',
                            'ref_no' => $test->id,
                            'image_path' => $path,
                            'image_name' => $photo->getClientOriginalName(),
                            'plant_id' => $test->plant_id,
                            'created_by' => auth()->id(),
                        ]);
                    }
                }

                // Update sample status
                $pendingRemaining = QcTest::where('sample_id', $test->sample_id)
                    ->where('id', '!=', $test->id)
                    ->where('overall_status', 'pending')
                    ->count();

                $test->sample->status = $pendingRemaining === 0 ? 'completed' : 'testing';
                $test->sample->save();

                return redirect()->route('quality.tests.index', ['status' => 'all'])->with('success', "Concrete Test {$test->test_no} executed: Avg {$avgStrength} MPa (" . strtoupper($overallStatus) . ")");
            }
            $test->remarks = $validated['remarks'] ?? null;
            $test->tested_by = auth()->id() ?: 1;
            $test->overall_status = 'pending';

            // Delete old measurements and results for recalculation
            QcTestMeasurement::where('qc_test_id', $test->id)->delete();
            QcTestResult::where('qc_test_id', $test->id)->delete();

            $parameters = QcTestParameter::where('test_type_id', $test->test_type_id)
                ->orderBy('display_order')
                ->get()
                ->keyBy('id');

            $rawMaterial = $test->testType->category === 'Raw Material';
            $readings = collect($validated['measurements'] ?? []);
            if ($rawMaterial) {
                // Ignore calculated values sent by the live preview and evaluate them below.
                $readings = $readings->filter(fn ($m) => ($param = $parameters->get($m['parameter_id'] ?? null)) && !$param->is_calculated);
                $byRow = $readings->groupBy(fn ($m) => $m['row_index'] ?? 0);
                $requiredRows = max(1, (int) $test->testType->specimen_count);
                foreach (array_unique(array_merge(range(0, $requiredRows - 1), $byRow->keys()->all())) as $row) {
                    $values = collect($byRow->get($row))->keyBy('parameter_id');
                    foreach ($parameters as $param) {
                        if (!$param->is_required || $param->is_calculated || ($row && $param->scope === 'test')) continue;
                        $value = $values->get($param->id);
                        $key = in_array($param->data_type, ['time', 'text'], true) ? 'value_text' : 'value_numeric';
                        if (!isset($value[$key]) || trim((string) $value[$key]) === '') {
                            throw \Illuminate\Validation\ValidationException::withMessages(['measurements' => "Enter {$param->name} for trial ".($row + 1).'.']);
                        }
                    }
                }
            }
            $validated['measurements'] = $readings->values()->all();

            // Group measurements by row_index (trials)
            $rowsGrouped = [];
            foreach ($validated['measurements'] as $m) {
                $rowIndex = isset($m['row_index']) ? (int)$m['row_index'] : 0;
                $rowsGrouped[$rowIndex][] = $m;
            }
            if (empty($rowsGrouped)) {
                $rowsGrouped[0] = $validated['measurements'];
            }

            $parameterValuesMap = []; // Stores array of numeric values per parameter across trials

            // Pre-populate shared test context variables (e.g. standard specimen area, dimensions)
            $sharedContext = [];
            if ($test->testType) {
                if ($test->testType->specimen_dimensions) {
                    $sharedContext['SPECIMEN_DIMENSIONS'] = $test->testType->specimen_dimensions;
                }
            }

            // Extract test-level variables from inputs
            foreach ($validated['measurements'] as $m) {
                $p = $parameters->get($m['parameter_id'] ?? null);
                if ($p && $p->code && ($p->scope === 'test' || ($m['row_index'] ?? 0) === 0)) {
                    if (isset($m['value_numeric']) && $m['value_numeric'] !== null && $m['value_numeric'] !== '') {
                        $sharedContext[$p->code] = (float)$m['value_numeric'];
                    } elseif (!empty($m['value_text'])) {
                        $sharedContext[$p->code] = $m['value_text'];
                    }
                }
            }

            // Process each specimen trial (row_index)
            foreach ($rowsGrouped as $rowIndex => $rowMeasurements) {
                $trialVariables = $sharedContext;

                // Save raw input measurements for this trial
                foreach ($rowMeasurements as $m) {
                    $paramId = $m['parameter_id'];
                    $param = $parameters->get($paramId);
                    if (!$param) continue;

                    $numVal = isset($m['value_numeric']) && $m['value_numeric'] !== '' ? (float) $m['value_numeric'] : null;
                    $txtVal = $m['value_text'] ?? null;

                    QcTestMeasurement::create([
                        'qc_test_id' => $test->id,
                        'parameter_id' => $paramId,
                        'value_numeric' => $numVal,
                        'value_text' => $txtVal,
                        'is_calculated' => false,
                        'row_index' => $rowIndex,
                    ]);

                    if ($param->code) {
                        if ($numVal !== null) {
                            $trialVariables[$param->code] = $numVal;
                            $parameterValuesMap[$param->id][] = $numVal;
                        } elseif ($txtVal !== null && $txtVal !== '') {
                            $trialVariables[$param->code] = $txtVal;
                        }
                    }
                }

                // Calculate formulas for this trial (specimen-level & test-level)
                foreach ($parameters as $param) {
                    if ($param->is_calculated && !empty($param->formula) && $param->scope !== 'summary') {
                        $calcVal = $this->formulaEngine->evaluateFormula($param->formula, $trialVariables);

                        if ($rawMaterial && $calcVal === null) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['measurements' => "Check the readings for {$param->name}. Its formula could not be evaluated."]);
                        }

                        QcTestMeasurement::create([
                            'qc_test_id' => $test->id,
                            'parameter_id' => $param->id,
                            'value_numeric' => $calcVal,
                            'value_text' => $calcVal !== null ? (string) round($calcVal, 4) : null,
                            'is_calculated' => true,
                            'row_index' => $rowIndex,
                        ]);

                        if ($param->code && $calcVal !== null) {
                            $trialVariables[$param->code] = $calcVal;
                            $parameterValuesMap[$param->id][] = $calcVal;
                        }
                    }
                }
            }

            // 3. Evaluate Summary Parameters (e.g. Average Strength across specimens)
            $summaryVariables = $sharedContext;
            foreach ($parameters as $param) {
                if ($param->code && !empty($parameterValuesMap[$param->id])) {
                    $vals = $parameterValuesMap[$param->id];
                    $summaryVariables[$param->code] = array_sum($vals) / count($vals);
                    // Also expose as array for AVG/SUM functions if needed
                    $summaryVariables['ALL_' . $param->code] = implode(',', $vals);
                }
            }

            foreach ($parameters as $param) {
                if ($param->is_calculated && !empty($param->formula) && $param->scope === 'summary') {
                    // Replace AVG(TOKEN) with mean of tokens if present
                    $calcFormula = preg_replace_callback('/AVG\(([A-Za-z0-9_]+)\)/i', function($m) use ($parameterValuesMap, $parameters) {
                        $targetCode = strtoupper($m[1]);
                        $foundParam = $parameters->firstWhere('code', $targetCode);
                        if ($foundParam && !empty($parameterValuesMap[$foundParam->id])) {
                            return (string)(array_sum($parameterValuesMap[$foundParam->id]) / count($parameterValuesMap[$foundParam->id]));
                        }
                        return '0';
                    }, $param->formula);

                    $calcVal = $this->formulaEngine->evaluateFormula($calcFormula, $summaryVariables);
                    if ($calcVal !== null) {
                        $parameterValuesMap[$param->id] = [$calcVal];
                        QcTestMeasurement::create([
                            'qc_test_id' => $test->id,
                            'parameter_id' => $param->id,
                            'value_numeric' => $calcVal,
                            'value_text' => (string) round($calcVal, 4),
                            'is_calculated' => true,
                            'row_index' => 0,
                        ]);
                    }
                }
            }

            // 4. Evaluate Pass / Fail against Acceptance Criteria
            $hasFailure = false;
            $hasEvaluated = false;

            foreach ($parameters as $param) {
                $vals = $parameterValuesMap[$param->id] ?? [];
                $numVal = !empty($vals) ? array_sum($vals) / count($vals) : null;

                $status = 'NONE';
                $snapshot = null;

                if ($param->hasAcceptanceRule()) {
                    $status = $this->formulaEngine->evaluateRule($param, $numVal);
                    $snapshot = [
                        'rule_type' => $param->rule_type,
                        'min_value' => $param->min_value,
                        'max_value' => $param->max_value,
                        'target_value' => $param->target_value,
                        'tolerance' => $param->tolerance,
                        'unit' => $param->unit,
                        'standard_reference' => $param->standard_reference,
                    ];
                    $hasEvaluated = true;
                    if ($status === 'FAIL') {
                        $hasFailure = true;
                    }
                }

                QcTestResult::create([
                    'qc_test_id' => $test->id,
                    'parameter_id' => $param->id,
                    'final_value' => $numVal,
                    'final_text' => $numVal !== null ? (string) round($numVal, 4) : null,
                    'status' => $status,
                    'criteria_snapshot' => $snapshot,
                ]);
            }

            // Hardened tests (core, flexural, UPV, rebound, RCPT): grade-dependent limits and quality grades.
            $hardenedFailed = app(\App\Services\QC\Hardened\HardenedResultService::class)->apply($test, $parameters, $parameterValuesMap);
            if ($hardenedFailed === true) {
                $hasFailure = true;
            }

            $test->overall_status = $hasFailure ? 'fail' : 'pass';
            if ($rawMaterial && !$hasEvaluated) {
                $test->overall_status = $validated['overall_status'] ?? 'hold';
            }
            $test->evaluated_at = now();
            $test->save();

            // Save uploaded photos
            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photo) {
                    $path = $photo->store('qc_tests', 'public');
                    Image::create([
                        'category' => 'QC_TEST',
                        'ref_no' => $test->id,
                        'image_path' => $path,
                        'image_name' => $photo->getClientOriginalName(),
                        'plant_id' => $test->plant_id,
                        'created_by' => auth()->id(),
                    ]);
                }
            }

            // Update sample status
            $sample->status = $sample->tests()->whereNull('evaluated_at')->exists() ? 'testing' : 'completed';
            $sample->save();

            if ($rawMaterial) {
                return redirect()->route('quality.tests.execute', ['test' => $test, 'view' => 1])
                    ->with('success', "Results saved for {$test->test_no}.");
            }

            return redirect()->route('quality.tests.completed')->with('success', "Test {$test->test_no} executed and evaluated as " . strtoupper($test->overall_status));
        });
    }

    public function approve(Request $request, QcTest $test)
    {
        $this->authorizeTest($test, 'approve');
        abort_unless($test->evaluated_at && in_array($test->overall_status, ['pass', 'fail'], true), 422, 'Only evaluated tests can be approved.');
        $test->approval_status = 'approved';
        $test->reviewed_by = auth()->id();
        $test->reviewed_at = now();
        $test->save();

        return redirect()->back()->with('success', "Test {$test->test_no} approved.");
    }

    public function markRetest(Request $request, QcTest $test)
    {
        $this->authorizeTest($test, 'edit');
        $validated = $request->validate([
            'retest_reason' => 'required|string|max:500',
        ]);

        $test->overall_status = 'retest';
        $test->fill(['approval_status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null]);
        $test->retest_reason = $validated['retest_reason'];
        $test->save();

        return redirect()->back()->with('success', "Test {$test->test_no} flagged for retest.");
    }
}
