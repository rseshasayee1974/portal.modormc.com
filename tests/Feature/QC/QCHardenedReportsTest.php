<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:31:39 Asia/Calcutta (UTC+05:30)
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
use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcSample;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSpecimen;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\CubeReportDataService;
use App\Services\QC\Hardened\HardenedReportService;
use App\Services\QC\Hardened\HardenedSummaryService;
use App\Services\QC\NonConformanceService;
use App\Services\QC\SpecimenCastingService;
use App\Services\QC\SpecimenLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QCHardenedReportsTest extends TestCase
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

        $names = ['QC_REPORT.VIEW', 'QC_REPORT.EXPORT', 'QC_TEST.VIEW', 'QC_TEST.UPDATE', 'QC_TEST.PDF'];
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

    private function cubeTest(int $age, int $castDaysAgo): QcTest
    {
        $sample = QcSample::factory()->create([
            'plant_id' => $this->plant->id, 'concrete_grade_id' => $this->m25->id, 'sample_date' => now()->subDays($castDaysAgo)->setTime(9, 0),
        ]);
        $test = QcTest::factory()->create([
            'plant_id' => $this->plant->id, 'sample_id' => $sample->id, 'test_type_id' => $this->cubeType->id,
            'age_days' => $age, 'scheduled_date' => $sample->scheduledTestDate($age), 'min_strength' => $age >= 28 ? 23.75 : 16.25,
        ]);
        app(SpecimenCastingService::class)->castSample($sample, $this->user->id);

        return $test->fresh();
    }

    private function submit(QcTest $test, array $loads): void
    {
        $this->post(route('quality.tests.submit', $test), [
            'test_date' => now()->toDateString(),
            'concrete_specimens' => collect($loads)->map(fn ($l, $i) => ['ident_mark' => 'C'.($i + 1), 'weight_kg' => $l === null ? null : 8.4, 'load_kn' => $l])->all(),
        ])->assertSessionHasNoErrors();
    }

    public function test_every_report_renders_and_strength_trend_has_chart_for_a_grade(): void
    {
        $this->submit($this->cubeTest(7, 7), [400, 410, 405]);
        $this->submit($this->cubeTest(28, 28), [680, 690, 685]);
        $this->cubeTest(7, 9);                                     // overdue
        QcLabEquipment::create(['plant_id' => $this->plant->id, 'code' => 'CTM-1', 'name' => 'CTM', 'equipment_type' => 'CTM']);

        foreach (array_keys(HardenedReportService::REPORTS) as $key) {
            $this->get(route('quality.reports.hardened', ['report' => $key, 'from' => now()->subDays(60)->toDateString()]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->component('Quality/Hardened/Reports', false)->where('report.key', $key));
        }

        $register = app(HardenedReportService::class)->build('cube_register', $this->plant->id, ['from' => now()->subDays(60)->toDateString()]);
        $this->assertCount(9, $register['rows']);
        $this->assertSame(1, collect(app(HardenedReportService::class)->build('due_overdue', $this->plant->id)['rows'])->where('state', 'overdue')->count());

        $trend = app(HardenedReportService::class)->build('strength_trend', $this->plant->id, ['from' => now()->subDays(60)->toDateString(), 'grade_id' => $this->m25->id]);
        $this->assertNotNull($trend['chart']);
        $this->assertSame(25.0, $trend['chart']['reference']['value']);
        $this->assertEqualsWithDelta(30.44, collect($trend['rows'])->pluck('avg28')->filter()->first(), 0.01);
    }

    public function test_excel_export_downloads_and_needs_permission(): void
    {
        $this->submit($this->cubeTest(28, 28), [680, 690, 685]);

        $response = $this->get(route('quality.reports.hardened.export', ['report' => 'cube_register', 'from' => now()->subDays(60)->toDateString()]));
        $response->assertOk();
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));

        $this->role->revokePermissionTo('QC_REPORT.EXPORT');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->get(route('quality.reports.hardened.export', ['report' => 'cube_register']))->assertForbidden();
    }

    public function test_certificate_keeps_set_with_excluded_cube_and_averages_valid_cubes_only(): void
    {
        $test = $this->cubeTest(28, 28);
        $ids = QcTestSpecimen::where('qc_test_id', $test->id)->orderBy('specimen_index')->pluck('id')->all();
        app(SpecimenLifecycleService::class)->transition([$ids[0]], 'damaged', $this->plant->id, ['remarks' => 'Corner broken'], $this->user->id);
        $this->submit($test, [null, 680, 690]);

        $sets = app(CubeReportDataService::class)->certificateSets($test->fresh());
        $this->assertCount(1, $sets);
        $this->assertSame(2, $sets[0]->specimens->count());
        $this->assertSame(1, $sets[0]->excluded_specimens->count());
        $this->assertEqualsWithDelta(30.44, $sets[0]->average_strength, 0.01);
        $this->assertStringContainsString('1 cube(s) excluded', $sets[0]->report_remarks);
        $this->assertSame(25.0, $sets[0]->grade_strength_mpa);

        $this->get(route('quality.tests.cube-report-pdf', ['test' => $test, 'inline' => 1]))->assertOk();
    }

    public function test_summary_counts_and_daily_digest_is_raised_once(): void
    {
        $this->cubeTest(7, 7);                 // due today, cast 7 days ago -> not demoulded
        $this->cubeTest(7, 9);                 // overdue
        app(NonConformanceService::class)->raiseManual($this->plant->id, ['severity' => 'minor', 'description' => 'X']);

        $summary = app(HardenedSummaryService::class)->summary($this->plant->id);
        $this->assertSame(1, $summary['due_today']);
        $this->assertSame(1, $summary['overdue']);
        $this->assertSame(1, $summary['open_ncrs']);
        $this->assertSame(6, $summary['not_demoulded']);

        $service = app(HardenedSummaryService::class);
        $message = $service->digest($this->plant);
        $service->digest($this->plant);
        $this->assertStringContainsString('1 cube set(s) overdue', $message);
        $this->assertSame(1, DashboardAlert::where('type', HardenedSummaryService::DIGEST_ALERT)->count());
    }
}
