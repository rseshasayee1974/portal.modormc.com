<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:26:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\DashboardAlert;
use App\Models\Plant;
use App\Models\QC\QcCuringLog;
use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcTestSpecimen;
use App\Services\PlantContextService;
use App\Services\QC\SpecimenLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Hardened concrete testing – curing board (demould, curing tanks, custody) and curing tank logs.
 */
class QCCuringController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_CURING';

    public const TEMPERATURE_ALERT_TYPE = 'qc_curing_temperature';

    private const BOARD_LIMIT = 1000;

    public function board(SpecimenLifecycleService $lifecycle)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();
        $alertAfter = (int) config('qc_hardened.demould_window_hours.alert_after', 48);

        $specimens = QcTestSpecimen::query()
            ->whereNotNull('specimen_code')
            ->whereHas('test', fn ($q) => $q->where('plant_id', $plantId))
            ->where(fn ($q) => $q->whereNull('lifecycle_status')->orWhereNotIn('lifecycle_status', ['tested', 'discarded']))
            ->where(fn ($q) => $q->whereNotNull('lifecycle_status')->orWhere('status', '!=', 'completed'))
            ->with([
                'set:id,qc_test_id,age_days,age_label,casting_date,scheduled_testing_date,place_of_casting',
                'test:id,sample_id,plant_id,age_days',
                'test.sample:id,sample_no,concrete_grade_id,customer_id,site_name,sample_origin,structure_element',
                'test.sample.concreteGrade:id,name',
                'test.sample.customer:id,legal_name',
                'curingTank:id,code,name',
            ])
            ->orderBy('id')
            ->limit(self::BOARD_LIMIT + 1)
            ->get();

        $truncated = $specimens->count() > self::BOARD_LIMIT;
        $rows = $specimens->take(self::BOARD_LIMIT)->map(function (QcTestSpecimen $specimen) use ($lifecycle, $alertAfter) {
            $status = $lifecycle->statusOf($specimen);
            $castAt = $specimen->set?->casting_date;
            $sample = $specimen->test?->sample;

            return [
                'id' => $specimen->id,
                'code' => $specimen->specimen_code,
                'status' => $status,
                'sample_no' => $sample?->sample_no,
                'grade' => $sample?->concreteGrade?->name,
                'customer' => $sample?->customer?->legal_name,
                'site' => $sample?->site_name,
                'origin' => $sample?->sample_origin,
                'structure_element' => $sample?->structure_element,
                'age_label' => $specimen->set?->age_label ?: (($specimen->test?->age_days ?? $specimen->set?->age_days).' Days'),
                'cast_at' => $castAt?->toDateString(),
                'demoulded_at' => $specimen->demoulded_at?->format('Y-m-d H:i'),
                'due_date' => $specimen->set?->scheduled_testing_date?->toDateString(),
                'tank' => $specimen->curingTank ? $specimen->curingTank->code.' · '.$specimen->curingTank->name : null,
                'received_condition' => $specimen->received_condition,
                'exclusion_reason' => $specimen->exclusion_reason,
                'demould_overdue' => $status === 'cast' && $castAt && $castAt->copy()->addHours($alertAfter)->isPast(),
            ];
        })->sortBy([['due_date', 'asc'], ['code', 'asc']])->values();

        return Inertia::render('Quality/Hardened/CuringBoard', [
            'specimens' => $rows,
            'truncated' => $truncated,
            'tanks' => $this->tanks($plantId),
            'conditions' => SpecimenLifecycleService::RECEIVED_CONDITIONS,
            'transitions' => collect(SpecimenLifecycleService::TRANSITIONS)->map(fn ($t) => $t[0]),
        ]);
    }

    public function transition(Request $request, SpecimenLifecycleService $lifecycle)
    {
        $this->authorizeModule('update');
        $plantId = app(PlantContextService::class)->requirePlantId();

        // TitleCaseInputs capitalises free text; these two are enums.
        foreach (['event', 'condition'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => strtolower(trim((string) $request->input($field)))]);
            }
        }

        $data = $request->validate([
            'event' =>['required', Rule::in(array_keys(SpecimenLifecycleService::TRANSITIONS))],
            'specimen_ids' => ['required', 'array', 'min:1', 'max:500'],
            'specimen_ids.*' => ['integer', 'distinct'],
            'event_at' => ['nullable', 'date'],
            'curing_tank_id' => ['nullable', 'integer'],
            'location' => ['nullable', 'string', 'max:150'],
            'condition' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $moved = $lifecycle->transition($data['specimen_ids'], $data['event'], $plantId, $data);

        return redirect()->back()->with('success', $moved->count().' specimen(s) updated: '.str_replace('_', ' ', $data['event']).'.');
    }

    public function logs(Request $request)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();

        $filters = $request->validate([
            'tank_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($filters['from'] ?? now()->subDays(30))->startOfDay();
        $to = Carbon::parse($filters['to'] ?? now())->endOfDay();

        $logs = QcCuringLog::where('plant_id', $plantId)
            ->when($filters['tank_id'] ?? null, fn ($q, $id) => $q->where('equipment_id', $id))
            ->whereBetween('logged_at', [$from, $to])
            ->with(['tank:id,code,name', 'logger:id,username'])
            ->orderByDesc('logged_at')
            ->limit(2000)
            ->get()
            ->map(fn (QcCuringLog $log) => [
                'id' => $log->id,
                'tank_id' => $log->equipment_id,
                'tank' => $log->tank ? $log->tank->code.' · '.$log->tank->name : null,
                'logged_at' => $log->logged_at->format('Y-m-d H:i'),
                'water_temp_c' => (float) $log->water_temp_c,
                'within_range' => $log->within_range,
                'logged_by' => $log->logger?->username,
                'remarks' => $log->remarks,
            ]);

        return Inertia::render('Quality/Hardened/CuringLogs', [
            'logs' => $logs,
            'tanks' => $this->tanks($plantId),
            'filters' => [
                'tank_id' => isset($filters['tank_id']) ? (int) $filters['tank_id'] : null,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
        ]);
    }

    public function storeLog(Request $request)
    {
        $this->authorizeModule('create');
        $plantId = app(PlantContextService::class)->requirePlantId();

        $data = $request->validate([
            'equipment_id' => ['required', 'integer', Rule::exists('mm_qc_lab_equipments', 'id')
                ->where('plant_id', $plantId)->where('equipment_type', QcLabEquipment::TYPE_CURING_TANK)
                ->where('is_active', true)->whereNull('deleted_at')],
            'logged_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString()],
            'water_temp_c' => ['required', 'numeric', 'between:0,60'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $tank = QcLabEquipment::findOrFail($data['equipment_id']);
        [$min, $max] = $this->range($tank);
        $temperature = (float) $data['water_temp_c'];
        $within = $temperature >= $min && $temperature <= $max;

        $log = QcCuringLog::create($data + [
            'plant_id' => $plantId,
            'within_range' => $within,
            'logged_by' => auth()->id(),
            'created_by' => auth()->id(),
        ]);

        if (!$within) {
            DashboardAlert::create([
                'type' => self::TEMPERATURE_ALERT_TYPE,
                'status' => 'active',
                'message' => sprintf(
                    'Curing temperature out of range: %s (%s) read %.1f °C at %s; allowed %.1f–%.1f °C.',
                    $tank->name, $tank->code, $temperature, $log->logged_at->format('d-m-Y H:i'), $min, $max
                ),
                'plant_id' => $plantId,
                'entity_id' => Plant::whereKey($plantId)->value('entity_id'),
                'date_time_on' => now(),
            ]);
        }

        return redirect()->back()->with(
            $within ? 'success' : 'error',
            $within ? 'Curing temperature recorded.' : "Recorded {$temperature} °C — outside the allowed {$min}–{$max} °C. A dashboard alert was raised."
        );
    }

    public function destroyLog(QcCuringLog $log)
    {
        $this->authorizeModule('update');
        abort_unless((int) $log->plant_id === app(PlantContextService::class)->requirePlantId(), 404);

        $log->updateQuietly(['deleted_by' => auth()->id()]);
        $log->delete();

        return redirect()->back()->with('success', 'Curing log removed.');
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function range(QcLabEquipment $tank): array
    {
        $default = config('qc_hardened.curing_temperature_c', ['min' => 25.0, 'max' => 29.0]);

        return [
            (float) ($tank->target_temp_min_c ?? $default['min']),
            (float) ($tank->target_temp_max_c ?? $default['max']),
        ];
    }

    private function tanks(int $plantId)
    {
        return QcLabEquipment::where('plant_id', $plantId)
            ->ofType(QcLabEquipment::TYPE_CURING_TANK)
            ->active()
            ->withCount(['specimensInTank as specimens_count' => fn ($q) => $q->where('lifecycle_status', 'curing')])
            ->orderBy('code')
            ->get()
            ->map(function (QcLabEquipment $tank) {
                [$min, $max] = $this->range($tank);
                $last = $tank->curingLogs()->latest('logged_at')->first(['logged_at', 'water_temp_c', 'within_range']);

                return [
                    'id' => $tank->id,
                    'code' => $tank->code,
                    'name' => $tank->name,
                    'label' => $tank->code.' · '.$tank->name,
                    'min' => $min,
                    'max' => $max,
                    'capacity' => $tank->capacity ? (int) $tank->capacity : null,
                    'specimens_count' => $tank->specimens_count,
                    'last_reading' => $last ? [
                        'logged_at' => $last->logged_at->format('Y-m-d H:i'),
                        'water_temp_c' => (float) $last->water_temp_c,
                        'within_range' => $last->within_range,
                    ] : null,
                ];
            })
            ->values();
    }
}
