<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:13:57 Asia/Calcutta (UTC+05:30)
*/

namespace Tests\Feature\QC;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireOtpVerification;
use App\Http\Middleware\SetEntityContext;
use App\Http\Middleware\SetEntityTimezone;
use App\Models\ConcreteGrade;
use App\Models\EntityUser;
use App\Models\Permission;
use App\Models\Plant;
use App\Models\QC\QcSample;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestResult;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\ConcreteCubeCalculator;
use App\Services\QC\Hardened\HardenedTestTypeInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QCHardenedTestTypesTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

    private User $user;

    private ConcreteGrade $m25;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware([
            SetEntityContext::class,
            RequireOtpVerification::class,
            SetEntityTimezone::class,
            HandleInertiaRequests::class,
        ]);
        $this->plant = Plant::factory()->create();
        $this->user = User::factory()->create(['is_active' => true]);
        session(['active_plant_id' => $this->plant->id, 'active_entity_id' => $this->plant->entity_id]);
        $this->actingAs($this->user);

        $names = ['QC_TEST.VIEW', 'QC_TEST.UPDATE', 'QC_CONFIG.CREATE'];
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => explode('.', $name)[0]]);
        }
        $role = Role::factory()->create();
        $role->givePermissionTo($names);
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $role->id,
        ]);

        $this->m25 = ConcreteGrade::create(['plant_id' => $this->plant->id, 'name' => 'M25', 'status' => true, 'characteristic_strength_mpa' => 25]);
        app(HardenedTestTypeInstaller::class)->install($this->plant->id, $this->user->id);
    }

    private function testOf(string $code): QcTest
    {
        $type = QcTestType::where('plant_id', $this->plant->id)->where('code', $code)->firstOrFail();
        $sample = QcSample::factory()->create(['plant_id' => $this->plant->id, 'concrete_grade_id' => $this->m25->id, 'sample_date' => now()->subDays(30)]);

        return QcTest::factory()->create([
            'plant_id' => $this->plant->id, 'sample_id' => $sample->id, 'test_type_id' => $type->id,
            'age_days' => null, 'min_strength' => null, 'target_strength' => null,
        ]);
    }

    /**
     * @param  array<string, list<float>>  $values  code => one value per row (test-level codes: one value)
     */
    private function submit(QcTest $test, array $values)
    {
        $parameters = $test->testType->parameters()->pluck('id', 'code');
        $measurements = [];
        foreach ($values as $code => $rows) {
            foreach ($rows as $row => $value) {
                $measurements[] = ['parameter_id' => $parameters[$code], 'value_numeric' => $value, 'row_index' => $row];
            }
        }

        return $this->post(route('quality.tests.submit', $test), ['test_date' => now()->toDateString(), 'measurements' => $measurements]);
    }

    private function resultOf(QcTest $test, string $code): QcTestResult
    {
        $id = $test->testType->parameters()->where('code', $code)->value('id');

        return QcTestResult::where('qc_test_id', $test->id)->where('parameter_id', $id)->firstOrFail();
    }

    public function test_installer_creates_seven_families_once(): void
    {
        $types = QcTestType::where('plant_id', $this->plant->id)->whereNotNull('test_family')->pluck('test_family')->sort()->values()->all();
        $this->assertSame(['core', 'flexural', 'rcpt', 'rebound', 'split_tensile', 'upv', 'water_permeability'], $types);
        $this->assertSame(9, QcTestType::where('code', 'CORE_IS516_P4')->first()->parameters()->count());

        $again = app(HardenedTestTypeInstaller::class)->install($this->plant->id);
        $this->assertSame([], $again['created']);
        $this->assertCount(7, $again['skipped']);

        // None of the hardened families may be treated as a cube test.
        $test = $this->testOf('CORE_IS516_P4');
        $this->assertFalse(app(ConcreteCubeCalculator::class)->supports($test->load('testType')));
    }

    public function test_install_route_requires_config_permission_and_reports(): void
    {
        $this->post(route('quality.config.test-types.install-hardened'))
            ->assertRedirect()->assertSessionHas('success', 'All hardened concrete test types are already set up for this plant.');

        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->post(route('quality.config.test-types.install-hardened'))->assertForbidden();
    }

    public function test_flexural_uses_fracture_position_and_discards_beams_near_support(): void
    {
        $test = $this->testOf('FLEXURAL_IS516');

        $this->submit($test, [
            'B_MM' => [150], 'D_MM' => [150], 'L_MM' => [600],
            'A_MM' => [250, 180, 150], 'P_KN' => [30, 32, 28],
        ])->assertSessionHasNoErrors();

        $values = $test->measurements()->where('parameter_id', $test->testType->parameters()->where('code', 'FB_MPA')->value('id'))->orderBy('row_index')->pluck('value_numeric')->map(fn ($v) => round((float) $v, 3))->all();
        $this->assertSame([5.333, 5.12, 3.733], $values);   // P·l/bd², 3Pa/bd², 3Pa/bd²

        $avg = $this->resultOf($test, 'AVG_FB');
        $this->assertSame('PASS', $avg->status);              // (5.333 + 5.12) / 2 = 5.23 >= 0.7·√25 = 3.5
        $this->assertStringContainsString('1 beam(s) discarded', $avg->final_text);
        $this->assertSame(3.5, (float) $avg->criteria_snapshot['required_mpa']);
        $this->assertSame('pass', $test->fresh()->overall_status);
    }

    public function test_split_tensile_strength(): void
    {
        $test = $this->testOf('SPLIT_TENSILE_IS5816');

        $this->submit($test, ['L_MM' => [300], 'D_MM' => [150], 'P_KN' => [200, 200, 200]])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(2.829, (float) $this->resultOf($test, 'AVG_FCT')->final_value, 0.001);   // 2P / (π l d)
    }

    public function test_core_acceptance_uses_grade_fck(): void
    {
        $test = $this->testOf('CORE_IS516_P4');
        $cores = ['D_MM' => [100, 100, 100], 'L_MM' => [150, 150, 150]];

        $this->submit($test, $cores + ['P_KN' => [160, 165, 150]])->assertSessionHasNoErrors();
        $cube = $test->measurements()->where('parameter_id', $test->testType->parameters()->where('code', 'FC_CUBE')->value('id'))->orderBy('row_index')->first();
        $this->assertEqualsWithDelta(24.07, (float) $cube->value_numeric, 0.01);   // 160 kN / 7854 mm² × 0.945 × 1.25
        $this->assertSame('PASS', $this->resultOf($test, 'AVG_FC_CUBE')->status);
        $this->assertSame('pass', $test->fresh()->overall_status);

        // One weak core below 0.75·fck (18.75 MPa) fails the test even though the average passes.
        $this->submit($test, $cores + ['P_KN' => [175, 175, 120]])->assertSessionHasNoErrors();
        $avg = $this->resultOf($test, 'AVG_FC_CUBE');
        $this->assertSame('FAIL', $avg->status);
        $this->assertSame(21.25, (float) $avg->criteria_snapshot['average_min_mpa']);
        $this->assertSame(18.75, (float) $avg->criteria_snapshot['individual_min_mpa']);
        $this->assertSame('fail', $test->fresh()->overall_status);
    }

    public function test_upv_grade_and_acceptance(): void
    {
        $test = $this->testOf('UPV_IS516_P5');
        $this->submit($test, ['PATH_MM' => [300, 300, 300], 'T_US' => [70, 68, 72]])->assertSessionHasNoErrors();
        $avg = $this->resultOf($test, 'AVG_V');
        $this->assertSame('PASS', $avg->status);
        $this->assertStringContainsString('Good concrete quality', $avg->final_text);

        $this->submit($test, ['PATH_MM' => [300, 300, 300], 'T_US' => [100, 95, 98]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Doubtful', $this->resultOf($test, 'AVG_V')->final_text);
        $this->assertSame('fail', $test->fresh()->overall_status);
    }

    public function test_rebound_band_and_correlation_estimate(): void
    {
        $test = $this->testOf('REBOUND_IS516_P5');

        $this->submit($test, [
            'CURVE_SLOPE' => [1.2], 'CURVE_INTERCEPT' => [-10],
            'R' => [31, 33, 32, 30, 34, 32, 31, 33, 32, 32],
        ])->assertSessionHasNoErrors();

        $this->assertStringContainsString('Good layer', $this->resultOf($test, 'AVG_R')->final_text);
        $this->assertSame('NONE', $this->resultOf($test, 'AVG_R')->status);
        $this->assertEqualsWithDelta(28.4, (float) $this->resultOf($test, 'EST_MPA')->final_value, 0.01);   // 1.2 × 32 − 10
        $this->submit($test, ['R' => array_fill(0, 10, 40), 'CURVE_SLOPE' => [1], 'CURVE_INTERCEPT' => [0]])
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('Good layer', $this->resultOf($test, 'AVG_R')->final_text);
    }

    public function test_permeability_and_rcpt_limits(): void
    {
        $perm = $this->testOf('WATER_PERM_EN12390_8');
        $this->submit($perm, ['DEPTH_MM' => [20, 30, 28]])->assertSessionHasNoErrors();
        $this->assertSame('FAIL', $this->resultOf($perm, 'AVG_DEPTH')->status);   // average 26 mm > 25 mm

        $rcpt = $this->testOf('RCPT_ASTM_C1202');
        $this->submit($rcpt, ['CHARGE_C' => [1800, 2100]])->assertSessionHasNoErrors();
        $avg = $this->resultOf($rcpt, 'AVG_CHARGE');
        $this->assertSame('PASS', $avg->status);                                 // 1950 C <= 2000 C
        $this->assertStringContainsString('Low chloride ion penetrability', $avg->final_text);
    }

    public function test_execute_form_does_not_offer_cube_layout_for_hardened_families(): void
    {
        $test = $this->testOf('CORE_IS516_P4');

        $this->get(route('quality.tests.execute', $test))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Quality/Tests/Execute', false)->where('isConcreteCubeTest', false));
        $this->assertSame(0, $test->sets()->count());
    }
}
