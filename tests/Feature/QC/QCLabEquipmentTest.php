<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:59:53 Asia/Calcutta (UTC+05:30)
*/

namespace Tests\Feature\QC;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireOtpVerification;
use App\Http\Middleware\SetEntityContext;
use App\Http\Middleware\SetEntityTimezone;
use App\Models\DashboardAlert;
use App\Models\EntityUser;
use App\Models\Permission;
use App\Models\Plant;
use App\Models\QC\QcEquipmentCalibration;
use App\Models\QC\QcLabEquipment;
use App\Models\Role;
use App\Models\User;
use App\Services\QC\CalibrationReminderService;
use App\Services\QC\EquipmentCalibrationGuard;
use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QCLabEquipmentTest extends TestCase
{
    use RefreshDatabase;

    private Plant $plant;

    private User $user;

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

        // Module access resolves through the user's role in the active entity / plant.
        $role = Role::factory()->create();
        $role->givePermissionTo(Permission::where('module', 'QC_EQUIPMENT')->get());
        EntityUser::create([
            'user_id' => $this->user->id, 'entity_id' => $this->plant->entity_id,
            'plant_id' => $this->plant->id, 'role_id' => $role->id,
        ]);
    }

    private function equipment(array $overrides = []): QcLabEquipment
    {
        return QcLabEquipment::create(array_replace([
            'plant_id' => $this->plant->id,
            'code' => 'CTM-01',
            'name' => 'CTM 2000 kN',
            'equipment_type' => QcLabEquipment::TYPE_CTM,
            'is_active' => true,
        ], $overrides));
    }

    private function calibrate(QcLabEquipment $equipment, string $from, string $until, string $result = 'pass'): QcEquipmentCalibration
    {
        return $equipment->calibrations()->create([
            'calibrated_on' => $from, 'valid_until' => $until, 'certificate_no' => 'CAL-'.$until, 'result' => $result,
        ]);
    }

    public function test_index_lists_plant_equipment_with_calibration_status(): void
    {
        $ctm = $this->equipment();
        $this->calibrate($ctm, now()->subMonth()->toDateString(), now()->addYear()->toDateString());
        $this->equipment(['plant_id' => Plant::factory()->create()->id, 'code' => 'OTHER']);

        $this->get(route('quality.config.lab-equipment.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Quality/Configuration/LabEquipment/Index', false)
                ->has('equipment', 1)
                ->where('equipment.0.code', 'CTM-01')
                ->where('equipment.0.calibration_status', 'valid'));
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        $this->get(route('quality.config.lab-equipment.index'))->assertForbidden();
        $this->post(route('quality.config.lab-equipment.store'), [])->assertForbidden();
    }

    public function test_store_normalises_code_and_rejects_duplicates_in_plant(): void
    {
        $payload = [
            'code' => ' ctm-02 ', 'name' => 'CTM 3000', 'equipment_type' => 'CTM',
            'target_temp_min_c' => 25, 'target_temp_max_c' => 29, 'is_active' => true,
        ];

        $this->post(route('quality.config.lab-equipment.store'), $payload)
            ->assertRedirect(route('quality.config.lab-equipment.index'));

        $this->assertDatabaseHas('mm_qc_lab_equipments', [
            'plant_id' => $this->plant->id, 'code' => 'CTM-02', 'created_by' => $this->user->id,
            'target_temp_min_c' => null, 'target_temp_max_c' => null,
        ]);

        $this->post(route('quality.config.lab-equipment.store'), $payload)->assertSessionHasErrors('code');

        // Input title-casing must not alter engineering units or enum values.
        $this->post(route('quality.config.lab-equipment.store'), [
            'code' => 'rh-1', 'name' => 'rebound hammer', 'equipment_type' => 'REBOUND_HAMMER',
            'capacity' => 2.207, 'capacity_unit' => 'kN',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('mm_qc_lab_equipments', [
            'code' => 'RH-1', 'equipment_type' => 'REBOUND_HAMMER', 'capacity_unit' => 'kN',
        ]);
    }

    public function test_curing_tank_keeps_temperature_limits_and_validates_order(): void
    {
        $this->post(route('quality.config.lab-equipment.store'), [
            'code' => 'TANK-1', 'name' => 'Curing Tank 1', 'equipment_type' => 'CURING_TANK',
            'target_temp_min_c' => 29, 'target_temp_max_c' => 25,
        ])->assertSessionHasErrors('target_temp_max_c');

        $this->post(route('quality.config.lab-equipment.store'), [
            'code' => 'TANK-1', 'name' => 'Curing Tank 1', 'equipment_type' => 'CURING_TANK',
            'target_temp_min_c' => 25, 'target_temp_max_c' => 29,
        ])->assertSessionHasNoErrors();

        $this->assertSame('25.00', QcLabEquipment::where('code', 'TANK-1')->value('target_temp_min_c'));
    }

    public function test_equipment_of_another_plant_returns_not_found(): void
    {
        $foreign = $this->equipment(['plant_id' => Plant::factory()->create()->id]);

        $this->put(route('quality.config.lab-equipment.update', $foreign), [
            'code' => 'X', 'name' => 'X', 'equipment_type' => 'CTM',
        ])->assertNotFound();
        $this->post(route('quality.config.lab-equipment.calibrations.store', $foreign), [])->assertNotFound();
        $this->delete(route('quality.config.lab-equipment.destroy', $foreign))->assertNotFound();
    }

    public function test_calibration_with_certificate_is_stored_and_downloadable(): void
    {
        Storage::fake('local');
        $ctm = $this->equipment();

        $this->post(route('quality.config.lab-equipment.calibrations.store', $ctm), [
            'calibrated_on' => now()->subDay()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'certificate_no' => 'NABL/123',
            'result' => 'pass',
            'certificate' => UploadedFile::fake()->createWithContent('cert.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
        ])->assertSessionHasNoErrors();

        $calibration = $ctm->calibrations()->firstOrFail();
        Storage::disk('local')->assertExists($calibration->certificate_path);

        $this->get(route('quality.config.lab-equipment.calibrations.certificate', $calibration))->assertOk();
    }

    public function test_calibration_dates_are_validated(): void
    {
        $ctm = $this->equipment();

        $this->post(route('quality.config.lab-equipment.calibrations.store', $ctm), [
            'calibrated_on' => now()->addDay()->toDateString(),
            'valid_until' => now()->toDateString(),
            'result' => 'pass',
        ])->assertSessionHasErrors(['calibrated_on', 'valid_until']);
    }

    public function test_guard_blocks_unusable_equipment_and_returns_valid_calibration(): void
    {
        $guard = app(EquipmentCalibrationGuard::class);
        $ctm = $this->equipment();

        $this->assertGuardFails(fn () => $guard->assertUsable($ctm, '2026-06-01', 'CTM', $this->plant->id), 'no valid calibration');

        $this->calibrate($ctm, '2025-01-01', '2025-12-31');
        $this->assertGuardFails(fn () => $guard->assertUsable($ctm, '2026-06-01', 'CTM', $this->plant->id), 'no valid calibration');

        $this->calibrate($ctm, '2026-01-01', '2026-12-31', 'fail');
        $this->assertGuardFails(fn () => $guard->assertUsable($ctm, '2026-06-01', 'CTM', $this->plant->id), 'no valid calibration');

        $good = $this->calibrate($ctm, '2026-02-01', '2027-01-31');
        $this->assertTrue($good->is($guard->assertUsable($ctm, '2026-06-01', 'CTM', $this->plant->id)));

        $this->assertGuardFails(fn () => $guard->assertUsable($ctm, '2026-06-01', 'CURING_TANK'), 'Select a CURING_TANK');
        $this->assertGuardFails(fn () => $guard->assertUsable($ctm, '2026-06-01', 'CTM', $this->plant->id + 1), 'active plant');

        $ctm->update(['is_active' => false]);
        $this->assertGuardFails(fn () => $guard->assertUsable($ctm, '2026-06-01', 'CTM', $this->plant->id), 'inactive');
    }

    public function test_status_reports_expiring_within_reminder_window(): void
    {
        config(['qc_hardened.calibration_reminder_days' => 15]);
        $guard = app(EquipmentCalibrationGuard::class);
        $ctm = $this->equipment();

        $this->assertSame('none', $guard->status($ctm, '2026-06-01'));
        $this->calibrate($ctm, '2026-01-01', '2026-06-10');
        $this->assertSame('expiring', $guard->status($ctm, '2026-06-01'));
        $this->assertSame('valid', $guard->status($ctm, '2026-05-01'));
        $this->assertSame('expired', $guard->status($ctm, '2026-06-11'));
    }

    public function test_reminder_service_raises_one_alert_per_equipment_per_day(): void
    {
        $ctm = $this->equipment();
        $this->calibrate($ctm, now()->subYear()->toDateString(), now()->addDays(5)->toDateString());
        $this->equipment(['code' => 'TANK-1', 'name' => 'Tank', 'equipment_type' => 'CURING_TANK']);
        $healthy = $this->equipment(['code' => 'UPV-1', 'name' => 'UPV', 'equipment_type' => 'UPV']);
        $this->calibrate($healthy, now()->subMonth()->toDateString(), now()->addYear()->toDateString());
        $this->equipment(['code' => 'OFF-1', 'name' => 'Retired', 'is_active' => false]);

        $service = app(CalibrationReminderService::class);
        $dry = $service->scanPlant($this->plant, true);
        $this->assertSame(2, $dry['due']);
        $this->assertSame(0, DashboardAlert::count());

        $first = $service->scanPlant($this->plant);
        $second = $service->scanPlant($this->plant);

        $this->assertSame(2, $first['created']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(2, DashboardAlert::where('type', CalibrationReminderService::ALERT_TYPE)->where('plant_id', $this->plant->id)->count());
    }

    public function test_destroy_soft_deletes_unreferenced_equipment(): void
    {
        $ctm = $this->equipment();

        $this->delete(route('quality.config.lab-equipment.destroy', $ctm))->assertRedirect();

        $this->assertSoftDeleted('mm_qc_lab_equipments', ['id' => $ctm->id, 'deleted_by' => $this->user->id]);
    }

    private function assertGuardFails(callable $call, string $messageFragment): void
    {
        try {
            $call();
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($messageFragment, collect($exception->errors())->flatten()->implode(' '));
            return;
        }
        $this->fail('Expected the calibration guard to reject the equipment.');
    }
}
