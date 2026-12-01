<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:47:19 Asia/Calcutta (UTC+05:30)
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
use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcSample;
use App\Models\QC\QcSpecimenEvent;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSpecimen;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\SpecimenCastingService;
use App\Services\QC\SpecimenLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QCHardenedTestingTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

    private User $user;

    private QcTestType $cubeType;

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

        $names = ['QC_TEST.VIEW', 'QC_TEST.UPDATE'];
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'QC_TEST']);
        }
        $role = Role::factory()->create();
        $role->givePermissionTo($names);
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $role->id,
        ]);

        $this->cubeType = QcTestType::factory()->create([
            'plant_id' => $this->plant->id, 'name' => 'Cube Compressive Strength', 'category' => 'Concrete', 'test_family' => 'cube_compressive',
        ]);
    }

    /**
     * Registered 7-day cube test cast $castDaysAgo days ago (3 coded specimens, one pending set).
     */
    private function cubeTest(int $castDaysAgo = 7, ?int $plantId = null, bool $register = true): QcTest
    {
        $plantId ??= $this->plant->id;
        $type = $plantId === $this->plant->id ? $this->cubeType : QcTestType::factory()->create([
            'plant_id' => $plantId, 'name' => 'Cube Compressive Strength', 'category' => 'Concrete', 'test_family' => 'cube_compressive',
        ]);
        $grade = ConcreteGrade::firstOrCreate(['plant_id' => $plantId, 'name' => 'M25'], ['status' => true]);
        $sample = QcSample::factory()->create([
            'plant_id' => $plantId, 'concrete_grade_id' => $grade->id, 'sample_date' => now()->subDays($castDaysAgo)->setTime(9, 0),
        ]);
        $test = QcTest::factory()->create([
            'plant_id' => $plantId, 'sample_id' => $sample->id, 'test_type_id' => $type->id, 'age_days' => 7,
            'scheduled_date' => $sample->scheduledTestDate(7), 'min_strength' => 16, 'target_strength' => 17.5,
        ]);
        if ($register) {
            app(SpecimenCastingService::class)->castSample($sample, $this->user->id);
        }

        return $test->fresh();
    }

    private function ctm(string $validUntil): QcLabEquipment
    {
        $ctm = QcLabEquipment::create(['plant_id' => $this->plant->id, 'code' => 'CTM-'.$validUntil, 'name' => 'CTM 2000', 'equipment_type' => 'CTM']);
        $ctm->calibrations()->create(['calibrated_on' => now()->subYear()->toDateString(), 'valid_until' => $validUntil, 'certificate_no' => 'CAL-9', 'result' => 'pass']);

        return $ctm;
    }

    private function submit(QcTest $test, array $rows, array $extra = [])
    {
        return $this->post(route('quality.tests.submit', $test), array_replace([
            'test_date' => now()->toDateString(),
            'concrete_specimens' => $rows,
        ], $extra));
    }

    private function rows(array $loads, array $overrides = []): array
    {
        return collect($loads)->map(fn ($load, $i) => array_replace([
            'ident_mark' => 'Specimen #'.($i + 1), 'weight_kg' => $load === null ? null : 8.4, 'load_kn' => $load, 'failure_type' => 'Normal non-explosive',
        ], $overrides[$i] ?? []))->all();
    }

    public function test_due_board_buckets_sets_and_reports_cube_readiness(): void
    {
        $overdue = $this->cubeTest(9);
        $today = $this->cubeTest(7);
        $upcoming = $this->cubeTest(4);
        $this->cubeTest(1);                                         // due in 6 days - still listed
        $this->cubeTest(-3);                                        // due in 10 days - beyond look-ahead
        $legacy = $this->cubeTest(7, null, false);                  // no sets yet
        $this->cubeTest(7, Plant::factory()->create()->id);         // other plant

        $ids = QcTestSpecimen::where('qc_test_id', $today->id)->orderBy('specimen_index')->pluck('id')->all();
        $lifecycle = app(SpecimenLifecycleService::class);
        $lifecycle->transition($ids, 'demoulded', $this->plant->id, ['event_at' => now()->subDays(6)], $this->user->id);
        $lifecycle->transition([$ids[0]], 'damaged', $this->plant->id, ['remarks' => 'Chipped'], $this->user->id);

        $this->get(route('quality.hardened.due'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Quality/Hardened/DueBoard', false)
                ->has('rows', 5)
                ->where('rows.0.test_id', $overdue->id)
                ->where('rows.0.bucket', 'overdue')
                ->where('rows.0.days_overdue', 2)
                ->where('rows', fn ($rows) => collect($rows)->firstWhere('test_id', $today->id)['bucket'] === 'today'
                    && collect($rows)->firstWhere('test_id', $today->id)['ready'] === 2
                    && collect($rows)->firstWhere('test_id', $today->id)['excluded'] === 1
                    && collect($rows)->firstWhere('test_id', $upcoming->id)['bucket'] === 'upcoming'
                    && collect($rows)->firstWhere('test_id', $legacy->id)['specimens'] === 0
                    && collect($rows)->firstWhere('test_id', $today->id)['window_hours'] === 2));
    }

    public function test_results_skip_damaged_cube_and_record_tested_events_once(): void
    {
        $test = $this->cubeTest();
        $ids = QcTestSpecimen::where('qc_test_id', $test->id)->orderBy('specimen_index')->pluck('id')->all();
        app(SpecimenLifecycleService::class)->transition([$ids[0]], 'damaged', $this->plant->id, ['remarks' => 'Broken corner'], $this->user->id);

        // Damaged cube has no reading; the two valid cubes average 20.20 MPa.
        $this->submit($test, $this->rows([null, 450, 459]))->assertSessionHasNoErrors()->assertRedirect();
        $this->submit($test, $this->rows([null, 450, 459]))->assertSessionHasNoErrors();

        $test->refresh();
        $set = $test->sets()->first();
        $this->assertSame('pass', $test->overall_status);
        $this->assertEqualsWithDelta(20.2, (float) $set->average_strength, 0.01);
        $this->assertSame(1, $test->results()->first()->criteria_snapshot['excluded_specimens']);

        $damaged = QcTestSpecimen::find($ids[0]);
        $this->assertNull($damaged->load_kn);
        $this->assertSame('damaged', $damaged->lifecycle_status);
        $this->assertSame(['tested', 'tested'], QcTestSpecimen::whereIn('id', [$ids[1], $ids[2]])->pluck('lifecycle_status')->all());
        $this->assertSame(2, QcSpecimenEvent::whereIn('specimen_id', $ids)->where('event', 'tested')->count());
    }

    public function test_valid_cube_without_reading_is_rejected(): void
    {
        $test = $this->cubeTest();

        $this->submit($test, $this->rows([null, 450, 459]))->assertSessionHasErrors('concrete_specimens.0.load_kn');
    }

    public function test_too_few_valid_cubes_marks_set_incomplete_for_retest(): void
    {
        $test = $this->cubeTest();
        $ids = QcTestSpecimen::where('qc_test_id', $test->id)->orderBy('specimen_index')->pluck('id')->all();
        app(SpecimenLifecycleService::class)->transition([$ids[0], $ids[1]], 'discarded', $this->plant->id, ['remarks' => 'Honeycombed'], $this->user->id);

        $this->submit($test, $this->rows([null, null, 459]))->assertSessionHasNoErrors();

        $set = $test->sets()->first();
        $this->assertSame('incomplete', $set->status);
        $this->assertNull($set->average_strength);
        $this->assertSame('retest', $test->fresh()->overall_status);
    }

    public function test_calibrated_ctm_is_recorded_and_expired_ctm_is_refused(): void
    {
        $test = $this->cubeTest();
        $good = $this->ctm(now()->addMonths(6)->toDateString());
        $expired = $this->ctm(now()->subDay()->toDateString());

        $this->submit($test, $this->rows([450, 455, 459]), ['ctm_equipment_id' => $expired->id])
            ->assertSessionHasErrors('ctm_equipment_id');

        $this->submit($test, $this->rows([450, 455, 459]), ['ctm_equipment_id' => $good->id])->assertSessionHasNoErrors();
        $set = $test->sets()->first();
        $this->assertSame($good->id, $set->ctm_equipment_id);
        $this->assertStringContainsString('CAL-9', $set->ctm_calibration_ref);
        $this->assertSame(3, QcSpecimenEvent::where('event', 'tested')->where('location', 'CTM 2000')->whereIn('specimen_id', $set->specimens()->pluck('id'))->count());
    }

    public function test_measured_size_replaces_nominal_area(): void
    {
        $test = $this->cubeTest();

        $this->submit($test, $this->rows([450, 450, 450], [
            0 => ['measured_length_mm' => 150, 'measured_width_mm' => 148, 'measured_height_mm' => 151],
        ]))->assertSessionHasNoErrors();

        $first = QcTestSpecimen::where('qc_test_id', $test->id)->orderBy('specimen_index')->first();
        $this->assertEqualsWithDelta(20.27, (float) $first->strength_mpa, 0.01);   // 450 kN / (150 x 148)
        $this->assertSame('148.00', $first->measured_width_mm);
        $this->assertEqualsWithDelta(22200, (float) $first->cross_sectional_area, 0.01);
    }

    public function test_coded_cubes_are_not_deleted_when_fewer_rows_are_sent(): void
    {
        $test = $this->cubeTest();

        $this->submit($test, $this->rows([450, 455]))->assertSessionHasNoErrors();

        $this->assertSame(3, QcTestSpecimen::where('qc_test_id', $test->id)->whereNotNull('specimen_code')->count());
    }

    public function test_execute_form_offers_plant_ctms_and_age_window(): void
    {
        $test = $this->cubeTest();
        $this->ctm(now()->addMonths(6)->toDateString());

        $this->get(route('quality.tests.execute', $test))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Quality/Tests/Execute', false)
                ->has('ctmOptions', 1)
                ->where('ctmOptions.0.status', 'valid')
                ->where('ageWindowHours', 2));
    }
}
