<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:05:27 Asia/Calcutta (UTC+05:30)
*/

namespace Tests\Feature\QC;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireOtpVerification;
use App\Http\Middleware\SetEntityContext;
use App\Http\Middleware\SetEntityTimezone;
use App\Models\ConcreteGrade;
use App\Models\DashboardAlert;
use App\Models\EntityUser;
use App\Models\Permission;
use App\Models\Plant;
use App\Models\QC\QcNonConformance;
use App\Models\QC\QcSample;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSet;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\ConformityEvaluationService;
use App\Services\QC\NonConformanceService;
use App\Services\QC\SpecimenCastingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QCNonConformanceTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

    private User $user;

    private Role $role;

    private ConcreteGrade $m25;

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

        $names = ['QC_NCR.VIEW', 'QC_NCR.CREATE', 'QC_NCR.UPDATE', 'QC_NCR.CLOSE', 'QC_TEST.VIEW', 'QC_TEST.UPDATE'];
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => explode('.', $name)[0]]);
        }
        $this->role = Role::factory()->create();
        $this->role->givePermissionTo($names);
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $this->role->id,
        ]);

        $this->m25 = ConcreteGrade::create(['plant_id' => $this->plant->id, 'name' => 'M25', 'status' => true, 'characteristic_strength_mpa' => 25, 'assumed_sd_mpa' => 4]);
        $this->cubeType = QcTestType::factory()->create([
            'plant_id' => $this->plant->id, 'name' => 'Cube Compressive Strength', 'category' => 'Concrete', 'test_family' => 'cube_compressive',
        ]);
    }

    private function registeredTest(int $age, int $castDaysAgo, float $min = 16.25): QcTest
    {
        $sample = QcSample::factory()->create([
            'plant_id' => $this->plant->id, 'concrete_grade_id' => $this->m25->id, 'sample_date' => now()->subDays($castDaysAgo)->setTime(9, 0),
        ]);
        $test = QcTest::factory()->create([
            'plant_id' => $this->plant->id, 'sample_id' => $sample->id, 'test_type_id' => $this->cubeType->id,
            'age_days' => $age, 'scheduled_date' => $sample->scheduledTestDate($age), 'min_strength' => $min, 'target_strength' => $min,
        ]);
        app(SpecimenCastingService::class)->castSample($sample, $this->user->id);

        return $test->fresh();
    }

    private function submit(QcTest $test, array $loads)
    {
        return $this->post(route('quality.tests.submit', $test), [
            'test_date' => now()->toDateString(),
            'concrete_specimens' => collect($loads)->map(fn ($l, $i) => ['ident_mark' => 'C'.($i + 1), 'weight_kg' => 8.4, 'load_kn' => $l])->all(),
        ]);
    }

    public function test_failed_set_raises_one_ncr_with_alert(): void
    {
        $test = $this->registeredTest(28, 28, 23.75);

        $this->submit($test, [450, 455, 460])->assertSessionHasNoErrors();   // ~20.2 MPa < 23.75
        $this->submit($test, [451, 455, 460])->assertSessionHasNoErrors();   // re-save: no duplicate

        $ncrs = QcNonConformance::where('qc_test_id', $test->id)->get();
        $this->assertCount(1, $ncrs);
        $this->assertSame('test_set', $ncrs[0]->source_type);
        $this->assertSame('major', $ncrs[0]->severity);
        $this->assertSame('open', $ncrs[0]->status);
        $this->assertSame($this->m25->id, $ncrs[0]->concrete_grade_id);
        $this->assertMatchesRegularExpression('/^NCR-\d{6}-0001$/', $ncrs[0]->ncr_no);
        $this->assertSame(1, DashboardAlert::where('type', NonConformanceService::OPENED_ALERT)->count());
    }

    public function test_early_age_failure_is_minor_and_outlier_raises_specimen_variation(): void
    {
        $sevenDay = $this->registeredTest(7, 7, 16.25);
        $this->submit($sevenDay, [300, 310, 305])->assertSessionHasNoErrors();
        $this->assertSame('minor', QcNonConformance::where('qc_test_id', $sevenDay->id)->value('severity'));

        $outlier = $this->registeredTest(28, 28, 23.75);
        $this->submit($outlier, [680, 690, 450])->assertSessionHasNoErrors();
        $ncr = QcNonConformance::where('qc_test_id', $outlier->id)->first();
        $this->assertSame('specimen_variation', $ncr->source_type);
        $this->assertStringContainsString('15%', $ncr->description);
    }

    public function test_failed_conformity_group_raises_critical_ncr_once(): void
    {
        foreach ([33, 34, 20.5, 33] as $i => $strength) {
            $sample = QcSample::factory()->create(['plant_id' => $this->plant->id, 'concrete_grade_id' => $this->m25->id, 'sample_date' => "2026-06-0".($i + 1)." 09:00:00"]);
            $test = QcTest::factory()->create(['plant_id' => $this->plant->id, 'sample_id' => $sample->id, 'test_type_id' => $this->cubeType->id, 'age_days' => 28, 'overall_status' => 'pass']);
            $test->sets()->create(['set_number' => 1, 'age_days' => 28, 'casting_date' => $sample->sample_date, 'status' => 'pass', 'average_strength' => $strength]);
        }

        app(ConformityEvaluationService::class)->rebuild($this->plant->id, $this->m25->id);
        app(ConformityEvaluationService::class)->rebuild($this->plant->id, $this->m25->id);

        $ncrs = QcNonConformance::where('source_type', 'conformity_group')->get();
        $this->assertCount(1, $ncrs);
        $this->assertSame('critical', $ncrs[0]->severity);
        $this->assertNotNull($ncrs[0]->conformity_group_id);
        $this->assertStringContainsString('group 1 of M25', $ncrs[0]->description);
    }

    public function test_overdue_scan_respects_grace_and_look_back_and_does_not_repeat(): void
    {
        config(['qc_hardened.overdue_ncr_after_days' => 2, 'qc_hardened.overdue_ncr_lookback_days' => 30]);
        $overdue = $this->registeredTest(7, 12);      // due 5 days ago
        $recent = $this->registeredTest(7, 8);        // due 1 day ago: within grace
        $ancient = $this->registeredTest(7, 50);      // due 43 days ago: beyond look-back

        $this->artisan('qc:overdue-ncr')->assertSuccessful();
        $this->artisan('qc:overdue-ncr')->assertSuccessful();

        $this->assertSame(1, QcNonConformance::where('source_type', 'overdue')->count());
        $this->assertSame($overdue->id, QcNonConformance::where('source_type', 'overdue')->value('qc_test_id'));
        $this->assertSame(0, QcNonConformance::whereIn('qc_test_id', [$recent->id, $ancient->id])->count());
    }

    public function test_numbers_are_sequential_per_plant_and_day(): void
    {
        $service = app(NonConformanceService::class);
        $first = $service->raiseManual($this->plant->id, ['severity' => 'minor', 'description' => 'A']);
        $second = $service->raiseManual($this->plant->id, ['severity' => 'minor', 'description' => 'B']);
        $other = $service->raiseManual(Plant::factory()->create()->id, ['severity' => 'minor', 'description' => 'C']);

        $prefix = 'NCR-'.Carbon::now()->format('ymd').'-';
        $this->assertSame($prefix.'0001', $first->ncr_no);
        $this->assertSame($prefix.'0002', $second->ncr_no);
        $this->assertSame($prefix.'0001', $other->ncr_no);
    }

    public function test_manual_ncr_and_capa_keep_text_as_typed(): void
    {
        $this->post(route('quality.hardened.ncr.store'), [
            'severity' => 'major', 'description' => 'honeycombing at column C4', 'concrete_grade_id' => $this->m25->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $ncr = QcNonConformance::firstOrFail();
        $this->assertSame('manual', $ncr->source_type);

        $this->put(route('quality.hardened.ncr.update', $ncr), [
            'severity' => 'major', 'root_cause' => 'pump blockage delayed placement by 90 min',
            'corrective_action' => 'core test at C4', 'investigation_method' => 'core',
        ])->assertSessionHasNoErrors();

        $ncr->refresh();
        $this->assertSame('pump blockage delayed placement by 90 min', $ncr->root_cause);
        $this->assertSame('investigating', $ncr->status);
        $this->assertSame('core', $ncr->investigation_method);
    }

    public function test_investigation_sample_blocks_closure_until_tests_complete(): void
    {
        $ncr = app(NonConformanceService::class)->raiseManual($this->plant->id, [
            'severity' => 'major', 'description' => 'Low strength', 'concrete_grade_id' => $this->m25->id,
            'root_cause' => 'Excess water', 'corrective_action' => 'Retrain operator',
        ]);
        $core = QcTestType::factory()->create(['plant_id' => $this->plant->id, 'name' => 'Core Compressive Strength', 'category' => 'Concrete', 'test_family' => 'core']);

        $this->post(route('quality.hardened.ncr.investigation-sample', $ncr), [
            'investigation_method' => 'core', 'sample_date' => now()->toDateString(),
            'structure_element' => 'Slab L3', 'test_type_ids' => [$core->id],
        ])->assertSessionHasNoErrors();

        $sample = QcSample::where('non_conformance_id', $ncr->id)->firstOrFail();
        $this->assertSame('in_situ', $sample->sample_origin);
        $this->assertSame($this->m25->id, $sample->concrete_grade_id);
        $this->assertSame(1, $sample->tests()->count());
        $this->assertSame('investigating', $ncr->fresh()->status);

        $this->post(route('quality.hardened.ncr.close', $ncr), ['decision' => 'accepted'])->assertSessionHasErrors('decision');

        $sample->tests()->update(['overall_status' => 'pass']);
        $this->post(route('quality.hardened.ncr.close', $ncr), ['decision' => 'accepted_with_concession', 'closure_remarks' => 'Cores 0.9 fck'])
            ->assertSessionHasNoErrors();

        $ncr->refresh();
        $this->assertSame('closed', $ncr->status);
        $this->assertSame('accepted_with_concession', $ncr->decision);
        $this->assertSame($this->user->id, $ncr->closed_by);
        $this->assertSame(1, DashboardAlert::where('type', NonConformanceService::CLOSED_ALERT)->count());

        $this->put(route('quality.hardened.ncr.update', $ncr), ['severity' => 'minor'])->assertSessionHasErrors('status');
    }

    public function test_major_ncr_needs_root_cause_but_minor_does_not(): void
    {
        $service = app(NonConformanceService::class);
        $major = $service->raiseManual($this->plant->id, ['severity' => 'major', 'description' => 'X']);
        $minor = $service->raiseManual($this->plant->id, ['severity' => 'minor', 'description' => 'Y']);

        $this->post(route('quality.hardened.ncr.close', $major), ['decision' => 'rejected'])->assertSessionHasErrors('root_cause');
        $this->post(route('quality.hardened.ncr.close', $major), [
            'decision' => 'rejected', 'root_cause' => 'Wrong mix', 'corrective_action' => 'Remove pour',
        ])->assertSessionHasNoErrors();
        $this->post(route('quality.hardened.ncr.close', $minor), ['decision' => 'accepted'])->assertSessionHasNoErrors();

        $this->assertSame(['closed', 'closed'], QcNonConformance::orderBy('id')->pluck('status')->all());
    }

    public function test_access_is_plant_scoped_and_close_needs_permission(): void
    {
        $foreign = app(NonConformanceService::class)->raiseManual(Plant::factory()->create()->id, ['severity' => 'minor', 'description' => 'Elsewhere']);
        $this->get(route('quality.hardened.ncr.show', $foreign))->assertNotFound();

        $own = app(NonConformanceService::class)->raiseManual($this->plant->id, ['severity' => 'minor', 'description' => 'Here']);
        $this->role->revokePermissionTo('QC_NCR.CLOSE');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->post(route('quality.hardened.ncr.close', $own), ['decision' => 'accepted'])->assertForbidden();
    }

    public function test_register_and_detail_pages_render(): void
    {
        $test = $this->registeredTest(28, 28, 23.75);
        $this->submit($test, [450, 455, 460]);
        $ncr = QcNonConformance::firstOrFail();

        $this->get(route('quality.hardened.ncr.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Quality/Hardened/NcrIndex', false)->has('ncrs', 1)->where('counts.open', 1));

        $this->get(route('quality.hardened.ncr.show', $ncr))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Quality/Hardened/NcrShow', false)
                ->where('ncr.ncr_no', $ncr->ncr_no)
                ->has('ncr.set.specimens', 3)
                ->where('ncr.test.id', $test->id));
    }
}
