<?php

/*
Author: ragul-onemodo
Created: 2026-12-01 15:29:23 Asia/Calcutta (UTC+05:30)
*/

namespace Tests\Feature\QC;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireOtpVerification;
use App\Http\Middleware\SetEntityContext;
use App\Http\Middleware\SetEntityTimezone;
use App\Models\EntityUser;
use App\Models\Permission;
use App\Models\Plant;
use App\Models\Product;
use App\Models\QC\QcSample;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\QcTestPresetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QCRawMaterialWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_presets_register_and_evaluate_one_lot_with_multiple_tests(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware([SetEntityContext::class, RequireOtpVerification::class, SetEntityTimezone::class, HandleInertiaRequests::class]);
        $plant = Plant::factory()->create();
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::factory()->create();
        foreach (['QC_SAMPLE.CREATE', 'QC_TEST.CREATE', 'QC_TEST.UPDATE', 'QC_TEST.VIEW', 'QC_CONFIG.CREATE'] as $permission) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web'], ['module' => explode('.', $permission)[0]]));
        }
        EntityUser::create(['user_id' => $user->id, 'entity_id' => $plant->entity_id, 'plant_id' => $plant->id, 'role_id' => $role->id]);
        $this->actingAs($user)->withSession(['active_plant_id' => $plant->id, 'active_entity_id' => $plant->entity_id]);
        $sand = Product::factory()->create(['plant_id' => $plant->id, 'is_service' => false, 'title' => 'Training sand']);
        foreach (['FA_MOISTURE_CONTENT', 'FA_BULKING'] as $code) {
            $preset = QcTestPresetService::getPreset($code);
            $this->post(route('quality.config.test-types.store'), [
                'code' => $code, 'name' => $preset['name'], 'category' => 'Raw Material',
                'material_type' => $sand->title, 'grid_config' => ['product_id' => $sand->id, 'unit' => '%'],
                'parameters' => $preset['parameters'], 'specimen_count' => 1,
            ])->assertSessionHasNoErrors();
        }
        $types = QcTestType::where('plant_id', $plant->id)->orderBy('id')->get();
        $this->get(route('quality.raw-material.create'))->assertInertia(fn ($page) => $page
            ->component('Quality/Samples/RawMaterial', false)->has('testTypes', 2));
        $payload = ['material_id' => $sand->id, 'sample_date' => '2026-12-01',
            'lot_reference' => 'SAND-01', 'test_type_ids' => $types->modelKeys()];
        $other = Product::factory()->create(['plant_id' => $plant->id, 'is_service' => false]);
        $this->post(route('quality.raw-material.store'), array_merge($payload, ['material_id' => $other->id]))
            ->assertSessionHasErrors('test_type_ids');
        $this->post(route('quality.raw-material.store'), $payload)->assertSessionHasNoErrors();
        $sample = QcSample::sole();
        $this->assertCount(2, $sample->tests);
        $test = $sample->tests->first();
        $this->assertNull($test->age_days);
        $this->get(route('quality.tests.execute', $test))->assertInertia(fn ($page) => $page
            ->where('isConcreteCubeTest', false)->has('test.sets', 0)->has('pendingMaterialTests', 1));
        $params = $test->testType->parameters->pluck('id', 'code');
        $data = ['test_date' => '2026-12-01', 'measurements' => [
            ['parameter_id' => $params['WET_WT'], 'value_numeric' => 520],
            ['parameter_id' => $params['DRY_WT'], 'value_numeric' => 500],
            ['parameter_id' => $params['MOISTURE'], 'value_numeric' => 999],
        ]];
        $this->post(route('quality.tests.submit', $test), $data)->assertSessionHasNoErrors()
            ->assertRedirect(route('quality.tests.execute', ['test' => $test, 'view' => 1]));
        $this->assertEquals(4.0, $test->results()->where('parameter_id', $params['MOISTURE'])->sole()->final_value);
        $this->assertSame('hold', $test->fresh()->overall_status);
        $this->assertSame('testing', $sample->fresh()->status);
        $data['measurements'][1]['value_numeric'] = 0;
        $this->post(route('quality.tests.submit', $test), $data)->assertSessionHasErrors('measurements');
        $this->assertEquals(4.0, $test->results()->where('parameter_id', $params['MOISTURE'])->sole()->final_value);
        $bulking = $sample->tests->last();
        $measurements = $bulking->testType->parameters->where('is_calculated', false)->values()
            ->map(fn ($parameter, $index) => ['parameter_id' => $parameter->id, 'value_numeric' => [240, 200][$index]]);
        $this->post(route('quality.tests.submit', $bulking), [
            'test_date' => '2026-12-01', 'measurements' => $measurements->all(), 'overall_status' => 'pass',
        ])->assertSessionHasNoErrors();
        $this->assertSame('completed', $sample->fresh()->status);
        $this->assertSame('pass', $bulking->fresh()->overall_status);
    }

    public function test_calculations_from_each_material_family_match_lab_inputs(): void
    {
        $examples = [
            ['CEMENT_COMPRESSIVE', ['CUBE_LENGTH' => 70.6, 'CUBE_WIDTH' => 70.6, 'LOAD_KN' => 250], 'STRENGTH', 50.16],
            ['FA_MOISTURE_CONTENT', ['WET_WT' => 520, 'DRY_WT' => 500], 'MOISTURE', 4],
            ['CA_ACV', ['A_WT' => 3000, 'B_WT' => 660], 'ACV', 22],
            ['WATER_TDS', ['SAMPLE_ML' => 100, 'DISH_WT' => 35, 'DRIED_WT' => 35.034, 'IGNITED_WT' => 35.0305], 'TDS_MGL', 340],
            ['ADMIX_SLUMP_RETENTION', ['INITIAL' => 150, 'FINAL' => 120], 'RETENTION', 80],
        ];
        $engine = app(\App\Services\QC\FormulaEngine::class);
        foreach ($examples as [$key, $values, $result, $expected]) {
            foreach (QcTestPresetService::getPreset($key)['parameters'] as $param) {
                if (!empty($param['formula'])) {
                    $values[$param['code']] = $engine->evaluateFormula($param['formula'], $values);
                }
            }
            $this->assertEqualsWithDelta($expected, $values[$result], 0.01, $key);
        }
    }
}
