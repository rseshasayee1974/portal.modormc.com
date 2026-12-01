<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:30:14 Asia/Calcutta (UTC+05:30)
*/

namespace Tests\Feature\QC;

use App\Http\Controllers\QC\QCCuringController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireOtpVerification;
use App\Http\Middleware\SetEntityContext;
use App\Http\Middleware\SetEntityTimezone;
use App\Models\ConcreteGrade;
use App\Models\DashboardAlert;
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
use App\Services\QC\InstallHardenedQcAccess;
use App\Services\QC\QcSetExecutionService;
use App\Services\QC\SpecimenCastingService;
use App\Services\QC\SpecimenLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QCCuringTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

    private User $user;

    private QcLabEquipment $tank;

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
        InstallHardenedQcAccess::installPermissions();
        $this->plant = Plant::factory()->create();
        $this->user = User::factory()->create(['is_active' => true]);
        session(['active_plant_id' => $this->plant->id, 'active_entity_id' => $this->plant->entity_id]);
        $this->actingAs($this->user);

        $role = Role::factory()->create();
        $role->givePermissionTo(Permission::where('module', 'QC_CURING')->get());
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $role->id,
        ]);

        $this->tank = QcLabEquipment::create([
            'plant_id' => $this->plant->id, 'code' => 'TANK-1', 'name' => 'Curing Tank 1',
            'equipment_type' => 'CURING_TANK', 'target_temp_min_c' => 25, 'target_temp_max_c' => 29, 'is_active' => true,
        ]);
    }

    /**
     * A sample with one cube test of the given age, registered (3 coded specimens).
     */
    private function castCubes(int $age = 7, ?int $plantId = null): QcTest
    {
        $plantId ??= $this->plant->id;
        $type = QcTestType::factory()->create([
            'plant_id' => $plantId, 'name' => 'Cube Compressive Strength', 'category' => 'Concrete', 'test_family' => 'cube_compressive',
        ]);
        $grade = ConcreteGrade::firstOrCreate(['plant_id' => $plantId, 'name' => 'M25'], ['status' => true]);
        $sample = QcSample::factory()->create([
            'plant_id' => $plantId, 'concrete_grade_id' => $grade->id, 'sample_date' => now()->subDays($age)->setTime(9, 0),
        ]);
        $test = QcTest::factory()->create([
            'plant_id' => $plantId, 'sample_id' => $sample->id, 'test_type_id' => $type->id,
            'age_days' => $age, 'min_strength' => 16, 'target_strength' => 17.5,
        ]);
        app(SpecimenCastingService::class)->castSample($sample, $this->user->id);

        return $test->fresh();
    }

    private function ids(QcTest $test): array
    {
        return QcTestSpecimen::where('qc_test_id', $test->id)->orderBy('specimen_index')->pluck('id')->all();
    }

    private function move(array $ids, string $event, array $meta = []): void
    {
        app(SpecimenLifecycleService::class)->transition($ids, $event, $this->plant->id, $meta + ['event_at' => now()->subHour()], $this->user->id);
    }

    public function test_specimens_follow_the_custody_lifecycle_with_events(): void
    {
        $ids = $this->ids($this->castCubes());

        $this->move($ids, 'demoulded');
        $this->move($ids, 'to_curing', ['curing_tank_id' => $this->tank->id]);
        $this->move($ids, 'dispatched', ['location' => 'Central lab']);
        $this->move($ids, 'received', ['condition' => 'good']);
        $this->move($ids, 'to_curing', ['curing_tank_id' => $this->tank->id]);

        $specimen = QcTestSpecimen::find($ids[0]);
        $this->assertSame('curing', $specimen->lifecycle_status);
        $this->assertSame($this->tank->id, $specimen->curing_tank_id);
        $this->assertNotNull($specimen->demoulded_at);
        $this->assertSame('good', $specimen->received_condition);
        $this->assertSame(
            ['cast', 'demoulded', 'to_curing', 'dispatched', 'received', 'to_curing'],
            QcSpecimenEvent::where('specimen_id', $ids[0])->orderBy('id')->pluck('event')->all()
        );
    }

    public function test_invalid_transition_changes_nothing(): void
    {
        $ids = $this->ids($this->castCubes());
        $this->move([$ids[0]], 'demoulded');

        try {
            $this->move($ids, 'to_curing', ['curing_tank_id' => $this->tank->id]);
            $this->fail('Expected the mixed selection to be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('(cast)', $e->errors()['specimen_ids'][0]);
        }

        $this->assertSame(['demoulded', 'cast', 'cast'], QcTestSpecimen::whereIn('id', $ids)->orderBy('specimen_index')->pluck('lifecycle_status')->all());
        $this->assertNull(QcTestSpecimen::find($ids[0])->curing_tank_id);
    }

    public function test_curing_requires_an_active_tank_of_the_plant(): void
    {
        $ids = $this->ids($this->castCubes());
        $this->move($ids, 'demoulded');
        $ctm = QcLabEquipment::create(['plant_id' => $this->plant->id, 'code' => 'CTM-1', 'name' => 'CTM', 'equipment_type' => 'CTM']);
        $foreignTank = QcLabEquipment::create(['plant_id' => Plant::factory()->create()->id, 'code' => 'T', 'name' => 'T', 'equipment_type' => 'CURING_TANK']);

        foreach ([null, $ctm->id, $foreignTank->id] as $tankId) {
            try {
                $this->move($ids, 'to_curing', ['curing_tank_id' => $tankId]);
                $this->fail('Expected tank validation to fail.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('curing_tank_id', $e->errors());
            }
        }
    }

    public function test_specimens_of_another_plant_are_rejected(): void
    {
        $foreign = $this->castCubes(7, Plant::factory()->create()->id);

        $local = $this->ids($this->castCubes())[0];
        $this->post(route('quality.hardened.specimens.transition'), [
            'event' => 'demoulded', 'specimen_ids' => [$local, $this->ids($foreign)[0]],
        ])->assertNotFound();
        $this->assertSame('cast', QcTestSpecimen::findOrFail($local)->lifecycle_status);
    }

    public function test_event_time_must_be_between_casting_and_now(): void
    {
        $ids = $this->ids($this->castCubes());
        $cast = QcSpecimenEvent::where('specimen_id', $ids[0])->where('event', 'cast')->firstOrFail();
        foreach ([$cast->event_at->copy()->subMinute(), now()->addMinute()] as $time) {
            $this->post(route('quality.hardened.specimens.transition'), [
                'event' => 'demoulded', 'specimen_ids' => $ids, 'event_at' => $time->toDateTimeString(),
            ])->assertSessionHasErrors('event_at');
        }
        $this->assertSame('cast', QcTestSpecimen::findOrFail($ids[0])->lifecycle_status);
    }

    public function test_damaged_requires_reason_and_excludes_specimen(): void
    {
        $ids = $this->ids($this->castCubes());

        try {
            $this->move([$ids[0]], 'damaged');
            $this->fail('Expected a reason to be required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('remarks', $e->errors());
        }

        $this->move([$ids[0]], 'damaged', ['remarks' => 'Corner broken in transit']);
        $specimen = QcTestSpecimen::find($ids[0]);
        $this->assertTrue($specimen->excluded_from_result);
        $this->assertSame('Corner broken in transit', $specimen->exclusion_reason);
    }

    public function test_set_average_skips_excluded_and_flags_too_few_valid(): void
    {
        $test = $this->castCubes();
        $ids = $this->ids($test);
        $this->move([$ids[0]], 'damaged', ['remarks' => 'Broken']);
        $set = $test->sets()->first();

        $payload = fn (array $loads) => ['sets' => [[
            'id' => $set->id,
            'testing_date' => now()->toDateString(),
            'specimens' => collect($ids)->map(fn ($id, $i) => ['id' => $id, 'weight_kg' => 8.4, 'load_kn' => $loads[$i]])->all(),
        ]]];

        // Excluded cube reads 900 kN (40 MPa); counting it would trip the 15% rule.
        app(QcSetExecutionService::class)->processExecution($test->fresh(), $payload([900, 450, 459]));
        $set->refresh();
        $this->assertSame('pass', $set->status);
        $this->assertEqualsWithDelta(20.2, (float) $set->average_strength, 0.01);
        app(QcSetExecutionService::class)->processExecution($test->fresh(), $payload([null, 450, 900]));
        $this->assertSame('retest', $set->fresh()->status);
        $this->assertSame(1, $set->fresh()->criteria_snapshot['excluded_specimens']);

        // A crushed cube is "tested" and can no longer be discarded (no dropping of results).
        try {
            $this->move([$ids[1]], 'discarded', ['remarks' => 'Honeycombed']);
            $this->fail('A tested cube must not be discardable.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('(tested)', $e->errors()['specimen_ids'][0]);
        }

        // Two cubes excluded before testing leave too few valid cubes.
        $second = $this->castCubes(7);
        $secondIds = $this->ids($second);
        $this->move([$secondIds[0]], 'damaged', ['remarks' => 'Broken']);
        $this->move([$secondIds[1]], 'discarded', ['remarks' => 'Honeycombed']);
        $secondSet = $second->sets()->first();
        app(QcSetExecutionService::class)->processExecution($second->fresh(), ['sets' => [[
            'id' => $secondSet->id,
            'testing_date' => now()->toDateString(),
            'specimens' => collect($secondIds)->map(fn ($id) => ['id' => $id, 'weight_kg' => 8.4, 'load_kn' => 459])->all(),
        ]]]);
        $secondSet->refresh();
        $this->assertSame('incomplete', $secondSet->status);
        $this->assertNull($secondSet->average_strength);
        $this->assertSame('retest', $second->fresh()->overall_status);
    }

    public function test_transition_endpoint_survives_input_title_casing(): void
    {
        $ids = $this->ids($this->castCubes());
        $this->move($ids, 'demoulded');
        $this->move($ids, 'dispatched');

        $this->post(route('quality.hardened.specimens.transition'), [
            'event' => 'received', 'specimen_ids' => $ids, 'condition' => 'minor_defect',
            'event_at' => now()->subMinutes(10)->format('Y-m-d H:i'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(3, QcTestSpecimen::whereIn('id', $ids)->where('lifecycle_status', 'received')->where('received_condition', 'minor_defect')->count());
    }

    public function test_board_lists_active_specimens_of_the_plant(): void
    {
        $ids = $this->ids($this->castCubes());
        $this->move([$ids[2]], 'discarded', ['remarks' => 'Bad mould']);
        $this->castCubes(7, Plant::factory()->create()->id);

        $this->get(route('quality.hardened.curing.board'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Quality/Hardened/CuringBoard', false)
                ->has('specimens', 2)
                ->where('specimens.0.status', 'cast')
                ->has('tanks', 1));
    }

    public function test_curing_log_flags_out_of_range_reading_with_alert(): void
    {
        $this->post(route('quality.hardened.curing-logs.store'), [
            'equipment_id' => $this->tank->id, 'logged_at' => now()->subHour()->format('Y-m-d H:i'), 'water_temp_c' => 27.2,
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, DashboardAlert::count());

        $this->post(route('quality.hardened.curing-logs.store'), [
            'equipment_id' => $this->tank->id, 'logged_at' => now()->format('Y-m-d H:i'), 'water_temp_c' => 31.5,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mm_qc_curing_logs', ['equipment_id' => $this->tank->id, 'water_temp_c' => 31.5, 'within_range' => false]);
        $this->assertSame(1, DashboardAlert::where('type', QCCuringController::TEMPERATURE_ALERT_TYPE)->where('plant_id', $this->plant->id)->count());
    }

    public function test_curing_log_rejects_tanks_of_other_plants_and_non_tanks(): void
    {
        $foreign = QcLabEquipment::create(['plant_id' => Plant::factory()->create()->id, 'code' => 'T', 'name' => 'T', 'equipment_type' => 'CURING_TANK']);
        $ctm = QcLabEquipment::create(['plant_id' => $this->plant->id, 'code' => 'CTM', 'name' => 'CTM', 'equipment_type' => 'CTM']);

        foreach ([$foreign->id, $ctm->id] as $id) {
            $this->post(route('quality.hardened.curing-logs.store'), [
                'equipment_id' => $id, 'logged_at' => now()->format('Y-m-d H:i'), 'water_temp_c' => 27,
            ])->assertSessionHasErrors('equipment_id');
        }
    }

    public function test_logs_page_renders(): void
    {
        $this->get(route('quality.hardened.curing-logs.index', ['tank_id' => $this->tank->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Quality/Hardened/CuringLogs', false)->where('filters.tank_id', $this->tank->id));
    }
}
