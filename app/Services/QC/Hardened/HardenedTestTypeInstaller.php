<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:12:27 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\QC\QcTestType;
use App\Models\QC\QcUnit;
use Illuminate\Support\Facades\DB;

/**
 * Creates the hardened concrete test types (with parameters) for a plant from the presets.
 * Existing test types with the same code are left untouched, so it is safe to run again.
 */
class HardenedTestTypeInstaller
{
    /**
     * @return array{created: list<string>, skipped: list<string>}
     */
    public function install(int $plantId, ?int $userId = null): array
    {
        $userId ??= auth()->id();
        $created = [];
        $skipped = [];

        DB::transaction(function () use ($plantId, $userId, &$created, &$skipped) {
            $units = QcUnit::query()->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('plant_id')->orWhere('plant_id', $plantId))
                ->get(['id', 'symbol'])
                ->keyBy(fn ($u) => (string) $u->symbol);

            foreach (HardenedTestPresets::all() as $preset) {
                $exists = QcTestType::where('code', $preset['code'])
                    ->where(fn ($q) => $q->where('plant_id', $plantId)->orWhereNull('plant_id'))
                    ->exists();
                if ($exists) {
                    $skipped[] = $preset['code'];
                    continue;
                }

                $type = QcTestType::create([
                    'plant_id' => $plantId,
                    'code' => $preset['code'],
                    'name' => $preset['name'],
                    'category' => $preset['category'],
                    'material_type' => 'Hardened Concrete',
                    'standard_reference' => $preset['standard'],
                    'calculation_type' => 'formula',
                    'layout_type' => 'MULTI_TRIAL',
                    'test_family' => $preset['test_family'],
                    'specimen_count' => $preset['specimen_count'],
                    'specimen_shape' => $preset['specimen_shape'],
                    'specimen_dimensions' => $preset['specimen_dimensions'],
                    'grid_config' => ['qc_test_type' => $preset['qc_test_type'], 'category' => $preset['category']],
                    'description' => $preset['description'],
                    'is_active' => true,
                    'created_by' => $userId,
                ]);

                foreach ($preset['parameters'] as $parameter) {
                    $type->parameters()->create(array_merge($parameter, [
                        'qc_unit_id' => $parameter['unit'] !== '' ? $units->get($parameter['unit'])?->id : null,
                        'standard_reference' => $preset['standard'],
                        'is_active' => true,
                        'created_by' => $userId,
                    ]));
                }
                $created[] = $preset['code'];
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }
}
