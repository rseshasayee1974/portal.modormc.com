<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:10:31 Asia/Calcutta (UTC+05:30)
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
use App\Models\QC\QcSpecimenEvent;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSpecimen;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\SamplingFrequencyService;
use App\Services\QC\SpecimenCastingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QCHardenedSamplingTest extends TestCase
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

        $names = ['QC_SAMPLE.VIEW', 'QC_SAMPLE.CREATE', 'QC_SAMPLE.UPDATE', 'QC_TEST.CREATE'];
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => explode('.', $name)[0]]);
        }
        $role = Role::factory()->create();
        $role->givePermissionTo($names);
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $role->id,
        ]);

        $this->cubeType = QcTestType::factory()->create([
            'plant_id' => $this->plant->id, 'code' => 'CUBE_CS', 'name' => 'Cube Compressive Strength',
            'category' => 'Concrete', 'test_family' => 'cube_compressive',
        ]);
    }

    private function sample(array $overrides = []): QcSample
    {
        $grade = ConcreteGrade::firstOrCreate(['plant_id' => $this->plant->id, 'name' => 'M25'], ['status' => true]);

        return QcSample::factory()->create(array_replace([
            'plant_id' => $this->plant->id, 'concrete_grade_id' => $grade->id,
            'sample_date' => '2026-11-20 10:00:00', 'source_location' => 'Batching Plant Discharge',
        ], $overrides));
    }

    private function test(QcSample $sample, int $age, ?QcTestType $type = null): QcTest
    {
        return QcTest::factory()->create([
            'plant_id' => $this->plant->id, 'sample_id' => $sample->id,
            'test_type_id' => ($type ?? $this->cubeType)->id, 'age_days' => $age,
        ]);
    }

    public function test_required_samples_follow_is_456_bands(): void
    {
        $service = app(SamplingFrequencyService::class);
        $expected = [0 => 0, 1 => 1, 5 => 1, 6 => 2, 15 => 2, 16 => 3, 30 => 3, 31 => 4, 50 => 4, 51 => 5, 100 => 5, 101 => 6, 150 => 6, 151 => 7];

        foreach ($expected as $quantity => $samples) {
            $this->assertSame($samples, $service->requiredSamples($quantity), "{$quantity} m3");
        }
    }

    public function test_casting_registers_coded_specimens_once_and_skips_other_tests(): void
    {
        $sample = $this->sample();
        $sevenDay = $this->test($sample, 7);
        $this->test($sample, 28);
        $sieve = QcTestType::factory()->create([
            'plant_id' => $this->plant->id, 'code' => 'SIEVE', 'name' => 'Aggregate Sieve Analysis', 'category' => 'Aggregate',
        ]);
        $this->test($sample, 7, $sieve);

        $service = app(SpecimenCastingService::class);
        $this->assertSame(6, $service->castSample($sample));
        $this->assertSame(0, $service->castSample($sample));

        $specimens = QcTestSpecimen::whereIn('qc_test_id', $sample->tests()->pluck('id'))->get();
        $this->assertCount(6, $specimens);
        $this->assertTrue($specimens->every(fn ($s) => $s->lifecycle_status === 'cast' && $s->specimen_code));
        $this->assertSame(6, $specimens->pluck('specimen_code')->unique()->count());
        $this->assertSame("CB-261120-{$sevenDay->id}-7D-1", $specimens->firstWhere('qc_test_id', $sevenDay->id)->specimen_code);

        $events = QcSpecimenEvent::whereIn('specimen_id', $specimens->pluck('id'))->get();
        $this->assertCount(6, $events);
        $this->assertTrue($events->every(fn ($e) => $e->event === 'cast' && $e->location === 'Batching Plant Discharge'));
    }

    public function test_code_keeps_nominal_age_after_set_is_tested_late(): void
    {
        $sample = $this->sample();
        $test = $this->test($sample, 7);
        $test->ensureSetsAndSpecimensInitialized();
        $test->sets()->update(['age_days' => 53]);

        app(SpecimenCastingService::class)->castSample($sample);

        $this->assertStringContainsString('-7D-', QcTestSpecimen::where('qc_test_id', $test->id)->value('specimen_code'));
    }

    public function test_sample_store_saves_casting_fields_and_registers_cubes(): void
    {
        $grade = ConcreteGrade::create(['plant_id' => $this->plant->id, 'name' => 'M30', 'status' => true]);

        $this->post(route('quality.samples.store'), [
            'sample_date' => '2026-11-25',
            'concrete_grade_id' => $grade->id,
            'test_type_ids' => [$this->cubeType->id],
            'schedule_milestones' => [7, 28],
            'sample_origin' => 'site',
            'pour_quantity_m3' => 6.5,
            'structure_element' => 'slab L3 grid B-C',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $sample = QcSample::where('plant_id', $this->plant->id)->latest('id')->firstOrFail();
        $this->assertSame('site', $sample->sample_origin);
        $this->assertSame('6.50', $sample->pour_quantity_m3);
        $this->assertSame(2, $sample->tests()->count());
        $this->assertSame(6, QcTestSpecimen::whereIn('qc_test_id', $sample->tests()->pluck('id'))->whereNotNull('specimen_code')->count());
    }

    public function test_sample_origin_is_validated(): void
    {
        $this->post(route('quality.samples.store'), [
            'sample_date' => '2026-11-25',
            'test_type_ids' => [$this->cubeType->id],
            'sample_origin' => 'lab',
        ])->assertSessionHasErrors('sample_origin');
    }

    public function test_labels_pdf_is_served_and_plant_scoped(): void
    {
        $sample = $this->sample();
        $this->test($sample, 7);

        $response = $this->get(route('quality.hardened.samples.labels', $sample));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
        $this->assertSame(3, QcTestSpecimen::whereNotNull('specimen_code')->count());

        $foreign = QcSample::factory()->create(['plant_id' => Plant::factory()->create()->id]);
        $this->get(route('quality.hardened.samples.labels', $foreign))->assertNotFound();
    }

    public function test_requirement_aggregates_same_day_pour_and_counts_samples(): void
    {
        $grade = ConcreteGrade::create(['plant_id' => $this->plant->id, 'name' => 'M25', 'status' => true]);
        // Minimal dispatch fixtures: customer, site and partner rows are irrelevant to the calculation.
        DB::statement('PRAGMA defer_foreign_keys = ON'); // checked at commit; RefreshDatabase rolls back
        $mix = DB::table('mm_mix_designs')->insertGetId([
            'plant_id' => $this->plant->id, 'concrete_grade_id' => $grade->id, 'partner_id' => 1,
            'design_name' => 'M25 Pump', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $load = fn (array $overrides) => DB::table('mm_dispatches')->insertGetId(array_replace([
            'plant_id' => $this->plant->id, 'customer_id' => 11, 'unload_site_id' => 21, 'mixdesign_id' => $mix,
            'dispatch_no' => 'D'.random_int(1000, 999999), 'dispatch_time' => '2026-11-20 09:00:00',
            'dispatch_status' => 'Delivered', 'delivered_qty' => 4, 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));

        $first = $load([]);
        $load(['dispatch_time' => '2026-11-20 17:30:00', 'delivered_qty' => 3]);
        $load(['dispatch_status' => 'Cancelled', 'delivered_qty' => 8]);
        $load(['dispatch_time' => '2026-11-21 09:00:00', 'delivered_qty' => 8]);
        $load(['unload_site_id' => 22, 'delivered_qty' => 8]);
        $this->sample(['dispatch_id' => $first]);

        $this->getJson(route('quality.hardened.sampling-requirement', ['dispatch_id' => $first]))
            ->assertOk()
            ->assertJson([
                'pour_date' => '2026-11-20', 'dispatch_count' => 2, 'quantity_m3' => 7,
                'required' => 2, 'taken' => 1, 'shortfall' => 1, 'concrete_grade_id' => $grade->id,
            ]);
    }

    public function test_requirement_endpoint_validates_dispatch_plant(): void
    {
        $this->getJson(route('quality.hardened.sampling-requirement', ['dispatch_id' => 999999]))
            ->assertStatus(422)->assertJsonValidationErrors('dispatch_id');
    }
}
