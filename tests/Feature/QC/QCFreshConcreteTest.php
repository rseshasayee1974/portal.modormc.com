<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 12:45:22 Asia/Calcutta (UTC+05:30)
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
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\FreshConcreteCheckService;
use App\Services\QC\Hardened\HardenedReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QCFreshConcreteTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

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
        $user = User::factory()->create(['is_active' => true]);
        session(['active_plant_id' => $this->plant->id, 'active_entity_id' => $this->plant->entity_id]);
        $this->actingAs($user);

        $names = ['QC_SAMPLE.VIEW', 'QC_SAMPLE.CREATE', 'QC_TEST.CREATE', 'QC_REPORT.VIEW'];
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => explode('.', $name)[0]]);
        }
        $role = Role::factory()->create();
        $role->givePermissionTo($names);
        EntityUser::create(['user_id' => $user->id, 'entity_id' => $this->plant->entity_id, 'plant_id' => $this->plant->id, 'role_id' => $role->id]);
    }

    private function statuses(array $readings): array
    {
        $result = app(FreshConcreteCheckService::class)->evaluate($readings);

        return ['overall' => $result['status']] + collect($result['checks'])->pluck('status', 'key')->all();
    }

    public function test_readings_are_checked_against_configured_limits(): void
    {
        config(['qc_hardened.fresh_concrete' => [
            'slump_tolerance_mm' => 25, 'max_concrete_temp_c' => 35,
            'density_kg_m3' => ['min' => 2300, 'max' => 2550], 'max_air_pct' => 3.0, 'air_entrained_pct' => ['min' => 4.0, 'max' => 7.0],
        ]]);

        $this->assertSame(
            ['overall' => 'pass', 'slump' => 'pass', 'temperature' => 'pass', 'density' => 'pass', 'air' => 'pass'],
            $this->statuses(['slump_mm' => 125, 'specified_slump_mm' => 100, 'concrete_temp_c' => 35, 'fresh_density_kg_m3' => 2400, 'air_content_pct' => 2.5])
        );
        $this->assertSame(
            ['overall' => 'fail', 'slump' => 'fail', 'temperature' => 'fail', 'density' => 'fail', 'air' => 'fail'],
            $this->statuses(['slump_mm' => 160, 'specified_slump_mm' => 100, 'concrete_temp_c' => 36, 'fresh_density_kg_m3' => 2200, 'air_content_pct' => 3.5])
        );
        // Air-entrained concrete uses the range instead of the maximum.
        $this->assertSame('pass', $this->statuses(['air_content_pct' => 5.0, 'air_entrained' => true])['air']);
        $this->assertSame('fail', $this->statuses(['air_content_pct' => 2.0, 'air_entrained' => true])['air']);
    }

    public function test_missing_readings_are_not_checked_rather_than_passed(): void
    {
        // A slump without a specified value cannot be judged.
        $this->assertSame(
            ['overall' => 'partial', 'slump' => 'not_checked', 'temperature' => 'pass', 'density' => 'not_checked', 'air' => 'not_checked'],
            $this->statuses(['slump_mm' => 120, 'concrete_temp_c' => 28])
        );
        $this->assertSame('not_checked', $this->statuses([])['overall']);
    }

    public function test_sample_store_saves_fresh_readings_and_report_lists_them(): void
    {
        $type = QcTestType::factory()->create(['plant_id' => $this->plant->id, 'name' => 'Cube Compressive Strength', 'category' => 'Concrete', 'test_family' => 'cube_compressive']);
        $grade = ConcreteGrade::create(['plant_id' => $this->plant->id, 'name' => 'M30', 'status' => true]);

        $this->post(route('quality.samples.store'), [
            'sample_date' => now()->toDateString(), 'concrete_grade_id' => $grade->id, 'test_type_ids' => [$type->id], 'schedule_milestones' => [7],
            'slump_mm' => 150, 'specified_slump_mm' => 100, 'concrete_temp_c' => 30,
            'fresh_density_kg_m3' => 2410, 'air_content_pct' => 1.8, 'air_entrained' => false,
        ])->assertSessionHasNoErrors();

        $sample = QcSample::where('plant_id', $this->plant->id)->latest('id')->firstOrFail();
        $this->assertSame(100.0, $sample->specified_slump_mm);
        $this->assertSame(2410.0, $sample->fresh_density_kg_m3);
        $this->assertSame(1.8, $sample->air_content_pct);
        config(['qc_hardened.fresh_concrete.slump_tolerance_mm' => 75]);

        $report = app(HardenedReportService::class)->build('fresh_concrete', $this->plant->id, ['from' => now()->subDay()->toDateString()]);
        $row = collect($report['rows'])->firstWhere('sample_no', $sample->sample_no);
        $this->assertSame('fail', $row['slump_check']);     // 150 vs 100 ± 25
        $this->assertSame('pass', $row['density_check']);
        $this->assertSame('fail', $row['state']);

        $this->get(route('quality.reports.hardened', ['report' => 'fresh_concrete']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('report.key', 'fresh_concrete'));
    }

    public function test_fresh_readings_are_validated(): void
    {
        $this->post(route('quality.samples.store'), [
            'sample_date' => now()->toDateString(), 'fresh_density_kg_m3' => 500, 'air_content_pct' => 40,
        ])->assertSessionHasErrors(['fresh_density_kg_m3', 'air_content_pct']);
    }
}
