<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:57:23 Asia/Calcutta (UTC+05:30)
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
use App\Models\QC\QcConformityGroup;
use App\Models\QC\QcGradeStatistic;
use App\Models\QC\QcSample;
use App\Models\QC\QcTest;
use App\Models\QC\QcTestSet;
use App\Models\QC\QcTestType;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\ConformityEvaluationService;
use App\Services\QC\SpecimenCastingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QCConformityTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

    private User $user;

    private ConcreteGrade $m25;

    private QcTestType $cubeType;

    private int $day = 0;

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

        $names = ['QC_CONFORMITY.VIEW', 'QC_TEST.VIEW', 'QC_TEST.UPDATE'];
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => explode('.', $name)[0]]);
        }
        $role = Role::factory()->create();
        $role->givePermissionTo($names);
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $role->id,
        ]);

        $this->m25 = ConcreteGrade::create([
            'plant_id' => $this->plant->id, 'name' => 'M25', 'status' => true,
            'characteristic_strength_mpa' => 25, 'assumed_sd_mpa' => 4,
        ]);
        $this->cubeType = QcTestType::factory()->create([
            'plant_id' => $this->plant->id, 'name' => 'Cube Compressive Strength', 'category' => 'Concrete', 'test_family' => 'cube_compressive',
        ]);
    }

    /**
     * An evaluated set (sample result) of the given age and grade, cast on consecutive days unless given.
     */
    private function sampleResult(float $strength, int $age = 28, ?ConcreteGrade $grade = null, string $status = 'pass', ?string $castOn = null): QcTestSet
    {
        $grade ??= $this->m25;
        $castOn ??= Carbon::parse('2026-06-01')->addDays($this->day++)->toDateString();
        $sample = QcSample::factory()->create(['plant_id' => $this->plant->id, 'concrete_grade_id' => $grade->id, 'sample_date' => $castOn.' 09:00:00']);
        $test = QcTest::factory()->create([
            'plant_id' => $this->plant->id, 'sample_id' => $sample->id, 'test_type_id' => $this->cubeType->id, 'age_days' => $age,
            'overall_status' => $status,
        ]);

        return $test->sets()->create([
            'set_number' => 1, 'age_days' => $age, 'casting_date' => $castOn, 'status' => $status, 'average_strength' => $strength,
        ]);
    }

    private function rebuild(?ConcreteGrade $grade = null): void
    {
        app(ConformityEvaluationService::class)->rebuild($this->plant->id, ($grade ?? $this->m25)->id);
    }

    public function test_table_11_limits_use_rounded_sd_term_and_band_margins(): void
    {
        $service = app(ConformityEvaluationService::class);

        $m25 = $service->criteria(25, null, 4.0);   // 25 + 3.3 = 28.3 -> 28.5; fck + 4 = 29 wins
        $this->assertSame(29.0, $m25['required_mean_mpa']);
        $this->assertSame(21.0, $m25['required_min_individual_mpa']);
        $this->assertSame('assumed', $m25['sd_source']);

        $m15 = $service->criteria(15, null, 3.5);   // 15 + 2.8875 -> 18.0; fck + 3 = 18
        $this->assertSame(18.0, $m15['required_mean_mpa']);
        $this->assertSame(12.0, $m15['required_min_individual_mpa']);

        $established = new QcGradeStatistic(['sd_mpa' => 6.0, 'sd_source' => 'established']);
        $high = $service->criteria(25, $established);   // 25 + 4.95 = 29.95 -> 30.0 beats 29
        $this->assertSame(30.0, $high['required_mean_mpa']);
        $this->assertSame('established', $high['sd_source']);
    }

    public function test_results_form_consecutive_groups_of_four_and_are_evaluated(): void
    {
        $g1 = collect([31, 30.5, 32, 29.8])->map(fn ($s) => $this->sampleResult($s));
        $g2 = collect([33, 34, 20.5, 33])->map(fn ($s) => $this->sampleResult($s));   // mean 30.1 ok, 20.5 < 21
        $open = $this->sampleResult(30);
        $this->sampleResult(18, 7);                                                     // 7-day: never grouped

        $this->rebuild();

        $groups = QcConformityGroup::where('plant_id', $this->plant->id)->orderBy('group_no')->get();
        $this->assertSame(['pass', 'fail', 'open'], $groups->pluck('status')->all());
        $this->assertSame(29.0, (float) $groups[0]->required_mean_mpa);
        $this->assertEqualsWithDelta(30.83, (float) $groups[0]->actual_mean_mpa, 0.01);
        $this->assertEqualsWithDelta(20.5, (float) $groups[1]->actual_min_individual_mpa, 0.01);
        $this->assertFalse((bool) $groups[1]->items()->where('sequence_no', 3)->value('individual_ok'));
        $this->assertSame(4, $groups[0]->items()->count());
        $this->assertSame('assumed', $groups[0]->sd_source);

        $this->assertSame(['pass'], $g1->map(fn ($s) => $s->fresh()->conformity_status)->unique()->values()->all());
        $this->assertSame(['fail'], $g2->map(fn ($s) => $s->fresh()->conformity_status)->unique()->values()->all());
        $this->assertSame('pending', $open->fresh()->conformity_status);
    }

    public function test_late_and_withdrawn_results_regroup_deterministically(): void
    {
        $sets = collect([31, 30.5, 32, 29.8, 30])->map(fn ($s) => $this->sampleResult($s));
        $this->rebuild();
        $this->assertSame(['pass', 'open'], QcConformityGroup::orderBy('group_no')->pluck('status')->all());

        // A result cast before all others arrives late: it becomes #1 of group 1.
        $early = $this->sampleResult(35, 28, null, 'pass', '2026-05-01');
        $this->rebuild();
        $this->assertSame($early->id, QcConformityGroup::where('group_no', 1)->first()->items()->where('sequence_no', 1)->value('qc_test_set_id'));
        $this->assertSame(2, QcConformityGroup::where('group_no', 2)->first()->items()->count());

        // Two results withdrawn for retest: only one (open) group remains.
        $sets[0]->update(['status' => 'retest']);
        $sets[1]->update(['status' => 'retest']);
        $this->rebuild();
        $this->assertSame(1, QcConformityGroup::count());
        $this->assertSame('pass', QcConformityGroup::first()->status);
        $this->assertNull($sets[0]->fresh()->conformity_status);
    }

    public function test_sd_becomes_established_after_thirty_results(): void
    {
        foreach (range(1, 29) as $i) {
            $this->sampleResult(30 + ($i % 5));
        }
        $this->rebuild();
        $stat = QcGradeStatistic::where('concrete_grade_id', $this->m25->id)->latest('computed_at')->first();
        $this->assertSame('assumed', $stat->sd_source);
        $this->assertSame('4.000', $stat->sd_mpa);

        $this->sampleResult(30);
        $this->rebuild();
        $stat = QcGradeStatistic::where('concrete_grade_id', $this->m25->id)->latest('computed_at')->first();
        $this->assertSame('established', $stat->sd_source);
        $this->assertSame(30, $stat->result_count);
        $this->assertEqualsWithDelta(1.41, (float) $stat->sd_mpa, 0.05);
        $this->assertSame(1, QcGradeStatistic::where('concrete_grade_id', $this->m25->id)->count(), 'one snapshot per day');
    }

    public function test_closed_group_keeps_the_limits_used_when_it_was_evaluated(): void
    {
        foreach ([31, 30, 32, 29] as $strength) {
            $this->sampleResult($strength);
        }
        $this->rebuild();
        $group = QcConformityGroup::firstOrFail();
        config(['qc_hardened.conformity.sd_multiplier' => 10]);
        $this->rebuild();
        $this->assertSame($group->criteria_snapshot, $group->fresh()->criteria_snapshot);
        $this->assertSame('pass', $group->fresh()->status);
    }

    public function test_grade_without_fck_is_not_applicable(): void
    {
        $unknown = ConcreteGrade::create(['plant_id' => $this->plant->id, 'name' => 'Special mix', 'status' => true]);
        $set = $this->sampleResult(30, 28, $unknown);

        $this->rebuild($unknown);

        $this->assertSame('not_applicable', $set->fresh()->conformity_status);
        $this->assertSame(0, QcConformityGroup::count());
    }

    public function test_seven_day_set_is_marked_not_applicable(): void
    {
        $set = $this->sampleResult(18, 7);

        app(ConformityEvaluationService::class)->refreshForSet($set);

        $this->assertSame('not_applicable', $set->fresh()->conformity_status);
    }

    public function test_saving_results_updates_conformity_after_commit(): void
    {
        foreach ([31, 30.5, 32] as $s) {
            $this->sampleResult($s);
        }
        $sample = QcSample::factory()->create(['plant_id' => $this->plant->id, 'concrete_grade_id' => $this->m25->id, 'sample_date' => now()->subDays(28)->setTime(9, 0)]);
        $test = QcTest::factory()->create([
            'plant_id' => $this->plant->id, 'sample_id' => $sample->id, 'test_type_id' => $this->cubeType->id, 'age_days' => 28,
            'min_strength' => 23.75, 'target_strength' => 25,
        ]);
        app(SpecimenCastingService::class)->castSample($sample, $this->user->id);

        $this->post(route('quality.tests.submit', $test), [
            'test_date' => now()->toDateString(),
            'concrete_specimens' => collect([675, 680, 684])->map(fn ($l, $i) => ['ident_mark' => 'C'.($i + 1), 'weight_kg' => 8.4, 'load_kn' => $l])->all(),
        ])->assertSessionHasNoErrors();

        $group = QcConformityGroup::where('plant_id', $this->plant->id)->where('group_no', 1)->first();
        $this->assertNotNull($group);
        $this->assertSame('pass', $group->status);
        $this->assertSame(4, $group->items()->count());
        $this->assertSame('pass', $test->sets()->first()->conformity_status);
    }

    public function test_conformity_page_shows_grade_summary_and_groups(): void
    {
        collect([31, 30.5, 32, 29.8, 30])->each(fn ($s) => $this->sampleResult($s));
        $this->rebuild();

        $this->get(route('quality.hardened.conformity'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Quality/Hardened/Conformity', false)
                ->has('grades', 1)
                ->where('grades.0.name', 'M25')
                ->where('grades.0.groups_pass', 1)
                ->where('grades.0.groups_open', 1)
                ->where('grades.0.required_mean', 29)
                ->where('grades.0.open_results', 1)
                ->where('grades.0.limits.margin_mean', 29)
                ->where('grades.0.limits.statistical_mean', 28.5)
                ->where('selectedGradeId', $this->m25->id)
                ->has('groups', 2)
                ->has('groups.1.items', 4));
    }

    public function test_conformity_page_requires_permission(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        $this->get(route('quality.hardened.conformity'))->assertForbidden();
    }
}
