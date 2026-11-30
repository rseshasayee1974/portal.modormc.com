<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:55:26 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\QC\QcEquipmentCalibration;
use App\Models\QC\QcLabEquipment;
use App\Services\PlantContextService;
use App\Services\QC\EquipmentCalibrationGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Laboratory equipment master (CTM, curing tanks, NDT instruments) and calibration records.
 */
class QCLabEquipmentController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_EQUIPMENT';

    private const CERTIFICATE_DISK = 'local';

    public const TYPE_LABELS = [
        QcLabEquipment::TYPE_CTM => 'Compression Testing Machine',
        QcLabEquipment::TYPE_FLEXURE => 'Flexural Testing Machine',
        QcLabEquipment::TYPE_REBOUND_HAMMER => 'Rebound Hammer',
        QcLabEquipment::TYPE_UPV => 'Ultrasonic Pulse Velocity Tester',
        QcLabEquipment::TYPE_CURING_TANK => 'Curing Tank',
        QcLabEquipment::TYPE_BALANCE => 'Weighing Balance',
        QcLabEquipment::TYPE_PERMEABILITY => 'Water Permeability Apparatus',
        QcLabEquipment::TYPE_RCPT => 'RCPT Apparatus',
    ];

    public function index(Request $request, EquipmentCalibrationGuard $guard)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();
        $reminderDays = (int) config('qc_hardened.calibration_reminder_days', 15);

        $equipment = QcLabEquipment::where('plant_id', $plantId)
            ->with(['calibrations' => fn ($q) => $q->with('creator:id,username')])
            ->orderBy('equipment_type')
            ->orderBy('code')
            ->get()
            ->map(function (QcLabEquipment $item) use ($guard, $reminderDays) {
                $current = $item->validCalibrationOn();
                $latest = $item->calibrations->first();

                return [
                    'id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'equipment_type' => $item->equipment_type,
                    'make_model' => $item->make_model,
                    'serial_no' => $item->serial_no,
                    'capacity' => $item->capacity,
                    'capacity_unit' => $item->capacity_unit,
                    'target_temp_min_c' => $item->target_temp_min_c,
                    'target_temp_max_c' => $item->target_temp_max_c,
                    'location' => $item->location,
                    'is_active' => $item->is_active,
                    'remarks' => $item->remarks,
                    'calibration_status' => $guard->status($item, null, $reminderDays),
                    'current_calibration' => $current ? $this->calibrationPayload($current) : null,
                    'latest_valid_until' => $latest?->valid_until?->toDateString(),
                    'calibrations' => $item->calibrations->map(fn ($c) => $this->calibrationPayload($c))->values(),
                ];
            });

        return Inertia::render('Quality/Configuration/LabEquipment/Index', [
            'equipment' => $equipment,
            'types' => collect(self::TYPE_LABELS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'reminderDays' => $reminderDays,
            'defaultCuringRange' => config('qc_hardened.curing_temperature_c'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeModule('create');
        $plantId = app(PlantContextService::class)->requirePlantId();

        $validated = $this->validateEquipment($request, $plantId);
        $validated['plant_id'] = $plantId;
        $validated['created_by'] = auth()->id();

        QcLabEquipment::create($validated);

        return redirect()->route('quality.config.lab-equipment.index')->with('success', 'Lab equipment added.');
    }

    public function update(Request $request, QcLabEquipment $equipment)
    {
        $this->authorizeModule('edit');
        $plantId = $this->assertPlant($equipment);

        $validated = $this->validateEquipment($request, $plantId, $equipment->id);
        $validated['updated_by'] = auth()->id();
        $equipment->update($validated);

        return redirect()->route('quality.config.lab-equipment.index')->with('success', 'Lab equipment updated.');
    }

    public function destroy(QcLabEquipment $equipment)
    {
        $this->authorizeModule('delete');
        $this->assertPlant($equipment);

        $inUse = $equipment->testSets()->exists() || $equipment->specimensInTank()->exists() || $equipment->curingLogs()->exists();
        if ($inUse) {
            return redirect()->back()->with('error', "{$equipment->name} is referenced by tests or curing records. Deactivate it instead.");
        }

        DB::transaction(function () use ($equipment) {
            $equipment->updateQuietly(['deleted_by' => auth()->id()]);
            $equipment->delete();
        });

        return redirect()->back()->with('success', 'Lab equipment removed.');
    }

    public function toggleActive(QcLabEquipment $equipment)
    {
        $this->authorizeModule('edit');
        $this->assertPlant($equipment);

        $equipment->update(['is_active' => !$equipment->is_active, 'updated_by' => auth()->id()]);

        return redirect()->back()->with('success', "{$equipment->name} is now ".($equipment->is_active ? 'active' : 'inactive').'.');
    }

    public function storeCalibration(Request $request, QcLabEquipment $equipment)
    {
        $this->authorizeModule('edit');
        $plantId = $this->assertPlant($equipment);

        // TitleCaseInputs turns "pass" into "Pass"; compare the enum case-insensitively.
        if ($request->filled('result')) {
            $request->merge(['result' => strtolower(trim((string) $request->input('result')))]);
        }

        $validated = $request->validate([
            'calibrated_on' => ['required', 'date', 'before_or_equal:today'],
            'valid_until' => ['required', 'date', 'after:calibrated_on'],
            'agency' => ['nullable', 'string', 'max:150'],
            'certificate_no' => ['nullable', 'string', 'max:100'],
            'result' => ['required', Rule::in(['pass', 'fail', 'conditional'])],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $path = $request->hasFile('certificate')
            ? $request->file('certificate')->store("qc/calibrations/{$plantId}", self::CERTIFICATE_DISK)
            : null;

        $equipment->calibrations()->create(collect($validated)->except('certificate')->all() + [
            'certificate_path' => $path,
            'created_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Calibration recorded.');
    }

    public function destroyCalibration(QcEquipmentCalibration $calibration)
    {
        $this->authorizeModule('delete');
        $this->assertPlant($calibration->equipment);

        $referenced = $calibration->equipment->testSets()
            ->where('ctm_calibration_ref', $calibration->reference())
            ->exists();
        if ($referenced) {
            return redirect()->back()->with('error', 'This calibration is referenced by recorded tests and cannot be removed.');
        }

        $calibration->updateQuietly(['deleted_by' => auth()->id()]);
        $calibration->delete();

        return redirect()->back()->with('success', 'Calibration removed.');
    }

    public function certificate(QcEquipmentCalibration $calibration)
    {
        $this->authorizeModule('menu');
        $this->assertPlant($calibration->equipment);

        abort_unless($calibration->certificate_path && Storage::disk(self::CERTIFICATE_DISK)->exists($calibration->certificate_path), 404);

        $extension = pathinfo($calibration->certificate_path, PATHINFO_EXTENSION);
        $name = 'calibration-'.($calibration->certificate_no ?: $calibration->id).'.'.$extension;

        return Storage::disk(self::CERTIFICATE_DISK)->response($calibration->certificate_path, preg_replace('/[^A-Za-z0-9._-]/', '-', $name));
    }

    private function validateEquipment(Request $request, int $plantId, ?int $ignoreId = null): array
    {
        // Normalise before validating so the per-plant uniqueness check is case-insensitive on any database.
        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }
        // TitleCaseInputs may rewrite enum values; restore their canonical case.
        if ($request->filled('equipment_type')) {
            $request->merge(['equipment_type' => strtoupper(trim((string) $request->input('equipment_type')))]);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('mm_qc_lab_equipments', 'code')
                ->where('plant_id', $plantId)->whereNull('deleted_at')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:150'],
            'equipment_type' => ['required', Rule::in(QcLabEquipment::TYPES)],
            'make_model' => ['nullable', 'string', 'max:150'],
            'serial_no' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'capacity_unit' => ['nullable', 'string', 'max:30'],
            'target_temp_min_c' => ['nullable', 'numeric', 'between:0,60'],
            'target_temp_max_c' => ['nullable', 'numeric', 'between:0,60', 'gte:target_temp_min_c'],
            'location' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));
        if ($validated['equipment_type'] !== QcLabEquipment::TYPE_CURING_TANK) {
            $validated['target_temp_min_c'] = null;
            $validated['target_temp_max_c'] = null;
        }

        return $validated;
    }

    private function assertPlant(?QcLabEquipment $equipment): int
    {
        $plantId = app(PlantContextService::class)->requirePlantId();
        abort_if(!$equipment || (int) $equipment->plant_id !== $plantId, 404);

        return $plantId;
    }

    private function calibrationPayload(QcEquipmentCalibration $calibration): array
    {
        return [
            'id' => $calibration->id,
            'calibrated_on' => $calibration->calibrated_on?->toDateString(),
            'valid_until' => $calibration->valid_until?->toDateString(),
            'agency' => $calibration->agency,
            'certificate_no' => $calibration->certificate_no,
            'result' => $calibration->result,
            'remarks' => $calibration->remarks,
            'has_certificate' => (bool) $calibration->certificate_path,
            'created_by_name' => $calibration->creator?->username,
            'reference' => $calibration->reference(),
        ];
    }
}
