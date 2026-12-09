<?php

/*
Author: Cipher
Created: 2026-10-21 15:50:31 Asia/Calcutta (UTC+05:30)
*/

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MobileAttendanceTest extends TestCase
{
    public function test_attendance_endpoints_return_one_shift_object_and_accept_documented_payloads(): void
    {
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()
            ->assertJsonPath('data.shift.start_time', '09:00:00')
            ->assertJsonPath('data.shift.end_time', '17:00:00')->assertJsonMissingPath('data.shifts');
        $id = $this->postJson('/api/mobile/v1/attendances/check-in', ['notes' => 'Starting work'])
            ->assertCreated()->assertJsonPath('data.shift.working_hours', 8)
            ->assertJsonMissingPath('data.shifts')->json('data.id');
        $this->getJson('/api/mobile/v1/attendances/'.$id)->assertOk()
            ->assertJsonPath('data.shift.name', 'Personnel shift');
        $this->getJson('/api/mobile/v1/attendances?from_date=2026-10-21&to_date=2026-10-21&per_page=20')
            ->assertOk()->assertJsonPath('data.data.0.shift.start_time', '09:00:00');
        $this->at('2026-10-21 17:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out', [])->assertOk()
            ->assertJsonPath('data.shift.end_time', '17:00:00')->assertJsonPath('data.worked_hours', '8.00');
    }

    private function prepareUserLinkTest(bool $admin = true): void
    {
        DB::table('mm_roles')->where('id', 1)->update(['code' => $admin ? 'ADMINISTRATOR' : 'EMPLOYEE']);
        DB::table('mm_personnels')->update(['entity_id' => 1]);
        (require database_path('migrations/2026_11_04_065519_create_mm_user_personnel_table.php'))->up();
        (require database_path('migrations/2026_11_04_071941_rename_user_personnel_to_personnel_user_rels.php'))->up();
        (require database_path('migrations/2026_11_04_112240_add_soft_deletes_to_personnel_user_rels.php'))->up();
        (require database_path('migrations/2026_11_04_112630_remove_deleted_by_from_personnel_user_rels.php'))->up();
        $this->assertFalse(Schema::hasColumn('mm_personnel_user_rels', 'deleted_by'));
        \Illuminate\Support\Facades\Route::put('/testing/personnel/{personnel}/user-link',
            [\App\Http\Controllers\UserPersonnelLinkController::class, 'update']);
        $this->actingAs(User::find(1));
        $this->withSession(['active_entity_id' => 1, 'active_plant_id' => 1]);
    }

    public function test_personnel_user_link_backfills_relinks_and_revokes_mobile_sessions(): void
    {
        $this->prepareUserLinkTest();
        $this->assertDatabaseHas('mm_personnel_user_rels', ['user_id' => 1, 'personnel_id' => 1]);
        // Release the second employee's existing login before selecting it.
        DB::table('mm_personnels')->where('id', 2)->update(['user_id' => null]);
        DB::table('mm_personnel_user_rels')->where('personnel_id', 2)->delete();
        User::find(2)->createToken('sales-mobile:app', ['sales-mobile']);
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => 2, 'enabled' => true])
            ->assertOk()->assertJsonPath('data.user_id', 2)->assertJsonPath('data.enabled', true);
        $this->assertDatabaseHas('mm_personnels', ['id' => 1, 'user_id' => 2]);
        $this->assertDatabaseHas('mm_personnel_user_rels', ['personnel_id' => 1, 'user_id' => 2, 'plant_id' => 1]);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertEquals(1, User::find(2)->personnel->id);
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => 2, 'enabled' => false])
            ->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertFalse((bool) User::find(2)->is_otp_enabled);
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => null, 'enabled' => false])->assertOk();
        $this->assertDatabaseHas('mm_personnels', ['id' => 1, 'user_id' => null]);
        $this->assertSoftDeleted('mm_personnel_user_rels', ['personnel_id' => 1, 'user_id' => 2]);
        $this->assertFalse(\App\Models\PersonnelUserRel::where('personnel_id', 1)->exists());
        $this->assertCount(0, User::find(2)->linkedPersonnel);
        $this->assertCount(0, \App\Models\Personnel::find(1)->linkedUsers);
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => 2, 'enabled' => true])->assertOk();
        $this->assertDatabaseHas('mm_personnel_user_rels', ['personnel_id' => 1, 'user_id' => 2, 'deleted_at' => null]);
        $this->assertSame(2, \App\Models\PersonnelUserRel::withTrashed()->where('personnel_id', 1)->count());
    }

    public function test_personnel_user_link_rejects_duplicate_foreign_inactive_and_missing_users(): void
    {
        $this->prepareUserLinkTest();
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => 2, 'enabled' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        DB::table('mm_personnels')->where('id', 2)->update(['user_id' => null]);
        DB::table('mm_entity_users')->where('user_id', 2)->update(['plant_id' => 2]);
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => 2, 'enabled' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        DB::table('mm_entity_users')->where('user_id', 2)->update(['plant_id' => 1]);
        DB::table('mm_users')->where('id', 2)->update(['is_active' => false]);
        foreach ([2, 9999, null] as $id) {
            $this->putJson('/testing/personnel/1/user-link', ['user_id' => $id, 'enabled' => true])
                ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        }
        DB::table('mm_personnels')->where('id', 2)->update(['plant_id' => 2]);
        $this->putJson('/testing/personnel/2/user-link', ['user_id' => null, 'enabled' => false])->assertNotFound();
        $this->assertDatabaseHas('mm_personnels', ['id' => 1, 'user_id' => 1]);
    }

    public function test_personnel_user_link_requires_an_administrator(): void
    {
        $this->prepareUserLinkTest(false);
        $this->putJson('/testing/personnel/1/user-link', ['user_id' => null, 'enabled' => false])->assertForbidden();
        $this->assertDatabaseHas('mm_personnel_user_rels', ['personnel_id' => 1, 'user_id' => 1]);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([201, false])]
    #[\PHPUnit\Framework\Attributes\TestWith([503, true])]
    public function test_create_login_reuses_existing_personnel_and_preserves_their_shift(int $mailStatus, bool $warning): void
    {
        $this->prepareUserLinkTest();
        config(['mail.default' => 'zeptomail_api', 'mail.from.address' => 'sender@example.test']);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake(['https://api.zeptomail.com/*' => \Illuminate\Support\Facades\Http::response([], $mailStatus)]);
        Schema::table('mm_entity_users', function (Blueprint $table) {
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
        });
        $admin = User::find(1);
        $admin->setRelation('roles', new \Illuminate\Database\Eloquent\Collection([
            new \App\Models\Role(['code' => 'SUPER_ADMIN', 'name' => 'Super Admin', 'guard_name' => 'web']),
        ]));
        $this->actingAs($admin);
        \Illuminate\Support\Facades\Route::post('/testing/create-personnel-login',
            [\App\Http\Controllers\UserController::class, 'store']);
        DB::table('mm_personnels')->where('id', 2)->update(['user_id' => null]);
        DB::table('mm_personnel_user_rels')->where('personnel_id', 2)->delete();
        $payload = [
            'personnel_id' => 2, 'username' => 'Existing Employee', 'email' => 'new-login@example.test',
            'password' => 'Example-password-123!', 'is_active' => true, 'is_otp_enabled' => true,
            'entity_users' => [['entity_id' => 1, 'plant_id' => 1, 'role_id' => 1]],
        ];
        $response = $this->postJson('/testing/create-personnel-login', $payload)->assertOk()->assertJsonPath('warning', $warning);
        $id = $response->json('user.id');
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request['to'][0]['email_address']['address'] === $payload['email']
            && $request['subject'] === 'Welcome to ModoRmc - Your Account Credentials');
        $this->assertDatabaseCount('mm_personnels', 2);
        $this->assertDatabaseHas('mm_personnels', ['id' => 2, 'user_id' => $id, 'shift_start_time' => '09:00:00', 'shift_end_time' => '17:00:00']);
        $this->assertDatabaseHas('mm_personnel_user_rels', ['personnel_id' => 2, 'user_id' => $id]);
        $this->assertTrue((bool) User::find($id)->is_otp_enabled);
        $this->postJson('/testing/create-personnel-login', array_replace($payload, ['email' => 'duplicate-login@example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors('personnel_id');
    }

    public function test_users_page_lists_only_available_personnel_in_the_selected_plant(): void
    {
        $this->prepareUserLinkTest();
        $admin = User::find(1);
        $admin->setRelation('roles', new \Illuminate\Database\Eloquent\Collection([
            new \App\Models\Role(['code' => 'SUPER_ADMIN', 'name' => 'Super Admin', 'guard_name' => 'web']),
        ]));
        $this->actingAs($admin);
        DB::table('mm_personnels')->where('id', 2)->update(['user_id' => null]);
        Schema::table('mm_personnels', function (Blueprint $table) {
            $table->string('email')->nullable(); $table->string('mobile')->nullable(); $table->string('last_name')->nullable();
        });
        DB::table('mm_personnels')->insert([
            ['id' => 3, 'plant_id' => 2, 'entity_id' => 1, 'status' => 'active', 'deleted_at' => null],
            ['id' => 4, 'plant_id' => 1, 'entity_id' => 1, 'status' => 'inactive', 'deleted_at' => null],
            ['id' => 5, 'plant_id' => 1, 'entity_id' => 1, 'status' => 'active', 'deleted_at' => now()],
        ]);
        $request = \Illuminate\Http\Request::create('/membership/users');
        $request->setUserResolver(fn () => $admin);
        $response = (new \App\Http\Controllers\UserController)->index($request);
        $props = (new \ReflectionProperty($response, 'props'))->getValue($response);
        $this->assertSame([2], $props['unlinkedPersonnel']->pluck('id')->all());
    }

    public function test_mobile_profile_includes_personnel_shift_times_without_an_assignment(): void
    {
        $method = new \ReflectionMethod(\App\Http\Controllers\Api\SalesMobile\AuthController::class, 'profile');
        foreach ([['08:00:00', '18:00:00', 10, false], ['22:00:00', '06:00:00', 8, true]] as [$start, $end, $hours, $night]) {
            DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => $start, 'shift_end_time' => $end]);
            $profile = $method->invoke(new \App\Http\Controllers\Api\SalesMobile\AuthController, User::find(1));
            $this->assertSame($start, $profile['shift']['start_time']);
            $this->assertSame($end, $profile['shift']['end_time']);
            $this->assertEquals($hours, $profile['shift']['working_hours']);
            $this->assertSame($night, $profile['shift']['is_night_shift']);
            $this->assertArrayNotHasKey('shifts', $profile);
        }
        DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => null, 'shift_end_time' => null]);
        $profile = $method->invoke(new \App\Http\Controllers\Api\SalesMobile\AuthController, User::find(1));
        $this->assertNull($profile['shift']);
        $this->assertArrayNotHasKey('shifts', $profile);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'attendance_test', 'database.connections.attendance_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.default' => 'array', 'session.driver' => 'array']);
        foreach ([
            'mm_users' => ['username', 'email', 'password', 'is_active', 'is_otp_enabled', 'lockout_until', 'default_plant_id', 'default_entity_id', 'mobile_access_revision'],
            'mm_entities' => ['name', 'is_suspended', 'time_zone'],
            'mm_plants' => ['name', 'entity_id', 'is_active', 'gstin'],
            'mm_roles' => ['name', 'code', 'guard_name'],
            'mm_permissions' => ['name', 'guard_name', 'module'],
            'mm_entity_users' => ['user_id', 'entity_id', 'plant_id', 'role_id'],
            'mm_personnels' => ['plant_id', 'entity_id', 'user_id', 'first_name', 'employee_code', 'status', 'joining_date', 'exit_date', 'shift_start_time', 'shift_end_time'],
            'mm_payroll_periods' => ['plant_id', 'from_date', 'to_date', 'status'],
            'mm_payslips' => ['plant_id', 'personnel_id', 'payroll_period_id', 'status'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        (require database_path('migrations/2026_12_08_173300_create_plant_holidays.php'))->up();
        foreach (['mm_role_has_permissions' => ['role_id', 'permission_id'], 'mm_model_has_roles' => ['role_id', 'model_id', 'model_type'], 'mm_model_has_permissions' => ['permission_id', 'model_id', 'model_type']] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->text($column);
                }
            });
        }
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_05_27_130300_create_mm_shifts_table.php'))->up();
        (require database_path('migrations/2026_05_27_130400_create_mm_attendances_table.php'))->up();
        (require database_path('migrations/2026_09_29_144938_add_notes_to_mm_attendances_table.php'))->up();
        DB::table('mm_entities')->insert(['id' => 1, 'time_zone' => 'Asia/Kolkata', 'is_suspended' => 0]);
        DB::table('mm_plants')->insert([
            ['id' => 1, 'entity_id' => 1, 'name' => 'Plant', 'is_active' => 1],
            ['id' => 2, 'entity_id' => 1, 'name' => 'Other plant', 'is_active' => 1],
        ]);
        DB::table('mm_roles')->insert(['id' => 1, 'name' => 'Employee', 'code' => 'EMPLOYEE', 'guard_name' => 'web']);
        foreach ([1, 2] as $id) {
            DB::table('mm_users')->insert(['id' => $id, 'username' => 'Employee '.$id, 'email' => 'employee'.$id.'@example.test', 'is_active' => 1, 'is_otp_enabled' => 1]);
            DB::table('mm_entity_users')->insert(['user_id' => $id, 'entity_id' => 1, 'plant_id' => 1, 'role_id' => 1]);
            DB::table('mm_personnels')->insert(['id' => $id, 'user_id' => $id, 'plant_id' => 1, 'status' => 'active', 'shift_start_time' => '09:00:00', 'shift_end_time' => '17:00:00']);
        }
        $token = User::findOrFail(1)->createToken('sales-mobile:test', ['sales-mobile'])->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Plant-Id' => '1']);
        $this->at('2026-10-21 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_consolidated_attendance_counts_filtered_days_per_employee(): void
    {
        $this->withSession(['active_plant_id' => 1]);
        Schema::table('mm_personnels', fn (Blueprint $table) => $table->string('employment_type')->default('permanent'));
        foreach ([[1, '2026-10-20', 'present', 8], [1, '2026-10-21', 'half_day', 4.5],
            [2, '2026-10-20', 'absent', 0], [2, '2026-10-19', 'present', 8]] as [$employee, $day, $status, $hours]) {
            DB::table('mm_attendances')->insert([
                'plant_id' => 1, 'personnel_id' => $employee, 'attendance_date' => $day,
                'status' => $status, 'worked_hours' => $hours,
                'check_in' => $hours ? $day.' 09:15:00' : null,
                'check_out' => $status === 'present' ? $day.' 17:15:00' : null,
            ]);
        }
        $service = app(\App\Services\Reports\AttendanceReportService::class);
        $params = ['start' => '2026-10-20', 'end' => '2026-10-21'];
        $result = $service->generate($params);
        $this->assertSame(2, $result['total_employees']);
        $this->assertSame(3, $result['total_records']);
        $this->assertSame(1, $result['transactions'][0]['half_day']);
        $this->assertSame(2, $result['transactions'][0]['recorded_days']);
        $this->assertSame(12.5, $result['transactions'][0]['worked_hours']);
        $this->assertSame(1, $result['transactions'][1]['absent']);
        $this->assertArrayNotHasKey('check_in', $result['columns']);
        $this->assertArrayNotHasKey('period_summary', $result);
        $employee = $service->generate($params + ['employee_id' => 1]);
        $this->assertSame(['2026-10-20', '2026-10-21'], $employee['transactions']->pluck('date')->all());
        $this->assertSame('09:15 AM', $employee['transactions'][0]['check_in']);
        $this->assertSame('05:15 PM', $employee['transactions'][0]['check_out']);
        $this->assertSame('—', $employee['transactions'][1]['check_out']);
        $this->assertSame(1, $employee['period_summary']['values']['half_day']);
        $this->assertSame(12.5, $employee['period_summary']['values']['worked_hours']);
        foreach ([$employee, $result] as $report) {
            $individual = isset($report['period_summary']);
            $sheet = app(\App\Services\Reports\ExcelExportService::class)
                ->generateExcelReport('attendance', $params['start'], $params['end'], $report)->getActiveSheet();
            $cells = collect($sheet->toArray())->flatten();
            $this->assertSame('Powered by Plant | Generated on 21 Oct 2026, 09:00 AM IST', $report['footer']);
            $this->assertTrue($cells->containsStrict($report['footer']));
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertSame($individual, $cells->containsStrict('05:15 PM'));
            $this->assertSame($individual, $cells->containsStrict('Consolidated attendance'));
            $html = view('reports.attendance_report', $report + [
                'reportBrand' => ['logo' => null, 'name' => '', 'address' => '', 'gstin' => ''],
            ])->render();
            $this->assertStringContainsString('src="'.$report['logo'].'"', $html);
            $this->assertStringContainsString($report['footer'], $html);
            $this->assertSame($individual, str_contains($html, '05:15 PM'));
            $this->assertSame($individual, str_contains($html, '<h3>Consolidated attendance</h3>'));
        }
        $filtered = $service->generate($params + ['attendance_status' => 'present', 'employee_id' => 1]);
        $this->assertSame(1, $filtered['total_records']);
        $this->assertSame(8.0, $filtered['totals']['worked_hours']);
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Kolkata'));
    }

    public function test_plant_holiday_setup_saves_edits_and_scopes_dates(): void
    {
        session(['active_plant_id' => 1]);
        $controller = new class extends \App\Http\Controllers\PlantHolidayController {
            protected function authorizeModule(string $action, ?string $module = null): void {}
        };
        $context = app(\App\Services\PlantContextService::class);
        $data = ['holiday_date' => '2026-10-20', 'name' => 'Local holiday', 'category' => 'government'];
        $request = fn ($payload) => \Illuminate\Http\Request::create('/', 'POST', $payload);
        $middleware = new \App\Http\Middleware\TitleCaseInputs();
        $middleware->handle($request($data), fn ($input) => $controller->store($input, $context));
        $holiday = \App\Models\PlantHoliday::firstOrFail();
        $this->assertSame('government', $holiday->category);
        $update = \Illuminate\Http\Request::create('/', 'PUT', array_replace($data, ['category' => 'other']));
        $middleware->handle($update, fn ($input) => $controller->update($input, $holiday, $context));
        $this->assertSame('other', $holiday->fresh()->category);
        try {
            $controller->update($request(array_replace($data, ['category' => 'invalid'])), $holiday, $context);
            $this->fail('Invalid holiday category was accepted.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertSame(['Select Government holiday or Other holiday.'], $error->errors()['category']);
        }
        try {
            $controller->store($request($data), $context);
            $this->fail('Duplicate date was accepted.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertArrayHasKey('holiday_date', $error->errors());
        }
        session(['active_plant_id' => 2]);
        $controller->store($request($data), $context);
        try {
            $controller->destroy($holiday, $context);
            $this->fail('Another plant removed the holiday.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        session(['active_plant_id' => 1]);
        $controller->destroy($holiday, $context);
        $this->assertDatabaseCount('mm_plant_holidays', 1);
    }

    public function test_manual_attendance_store_skips_rows_without_check_in(): void
    {
        session(['active_plant_id' => 1]);
        Schema::table('mm_personnels', fn (Blueprint $table) => $table->string('employment_type')->default('permanent'));
        $controller = new class extends \App\Http\Controllers\AttendanceController {
            protected function authorizeModule(string $action, ?string $module = null): void {}
        };
        $day = '2026-10-21';
        $checkedIn = ['personnel_id' => 1, 'status' => 'present', 'check_in' => "$day 09:00:00"];
        $blank = ['personnel_id' => 2, 'status' => 'present', 'check_out' => "$day 17:00:00"];
        $store = fn ($data) => $controller->store(\Illuminate\Http\Request::create('/', 'POST', ['attendance_date' => $day] + $data));
        $store(['attendances' => [$checkedIn, $blank]]);
        $this->assertDatabaseCount('mm_attendances', 1);
        $this->assertDatabaseHas('mm_attendances', ['personnel_id' => 1, 'check_in' => "$day 09:00:00", 'check_out' => null]);
        $store($blank);
        $store(['attendances' => [array_replace($checkedIn, ['check_in' => null]), $blank]]);
        $this->assertDatabaseCount('mm_attendances', 1);
        $this->assertDatabaseHas('mm_attendances', ['personnel_id' => 1, 'check_in' => "$day 09:00:00"]);
    }

    public function test_consolidated_weekoffs_include_only_unmarked_sundays_during_employment(): void
    {
        $this->withSession(['active_plant_id' => 1]);
        Schema::table('mm_personnels', fn (Blueprint $table) => $table->string('employment_type')->default('permanent'));
        DB::table('mm_personnels')->where('id', 2)->update(['joining_date' => '2026-10-18', 'exit_date' => '2026-10-24']);
        DB::table('mm_attendances')->insert([
            ['plant_id' => 1, 'personnel_id' => 1, 'attendance_date' => '2026-10-11', 'status' => 'present'],
            ['plant_id' => 1, 'personnel_id' => 1, 'attendance_date' => '2026-10-18', 'status' => 'weekoff'],
        ]);
        $params = ['start' => '2026-10-11', 'end' => '2026-10-25'];
        $service = app(\App\Services\Reports\AttendanceReportService::class);
        $all = $service->generate($params);
        $this->assertSame([2, 1], $all['transactions']->pluck('weekoff')->all());
        $this->assertSame(2, $all['total_records']);
        $this->assertSame(3, $all['totals']['weekoff']);
        $this->assertSame(0, $all['totals']['absent']);
        $individual = $service->generate($params + ['employee_id' => 2]);
        $this->assertSame(1, $individual['period_summary']['values']['weekoff']);
        $this->assertCount(1, $individual['transactions']);
        $off = $individual['transactions']->first();
        $this->assertSame('2026-10-18', $off['date']);
        $this->assertSame('Paid Week Off', $off['status_label']);
        $this->assertSame('', $off['check_in']);
        $this->assertSame('', $off['check_out']);
        $this->assertSame(0, $individual['period_summary']['values']['recorded_days']);
        $mixed = $service->generate($params + ['employee_id' => 1]);
        $this->assertSame(['2026-10-11', '2026-10-18', '2026-10-25'], $mixed['transactions']->pluck('date')->all());
        $this->assertSame(['present', 'weekoff', 'weekoff'], $mixed['transactions']->pluck('status')->all());
        $sheet = app(\App\Services\Reports\ExcelExportService::class)
            ->generateExcelReport('attendance', $params['start'], $params['end'], $individual)->getActiveSheet();
        $excelRow = collect($sheet->toArray())->first(fn ($row) => $row[0] === $off['date']);
        $this->assertSame('Paid Week Off', $excelRow[4]);
        $this->assertNull($excelRow[5]);
        $this->assertNull($excelRow[6]);
        $html = view('reports.attendance_report', $individual + [
            'reportBrand' => ['logo' => null, 'name' => '', 'address' => '', 'gstin' => ''],
        ])->render();
        $this->assertMatchesRegularExpression('/Paid Week Off<\/td>\s*<td[^>]*><\/td>\s*<td[^>]*><\/td>/', $html);
        $onlyOff = $service->generate($params + ['attendance_status' => 'weekoff']);
        $this->assertSame(3, $onlyOff['totals']['weekoff']);
        $onlyPresent = $service->generate($params + ['attendance_status' => 'present']);
        $this->assertSame(0, $onlyPresent['totals']['weekoff']);
        foreach ([[1, '2026-10-25', 'government'], [1, '2026-10-21', 'other'], [1, '2026-10-11', 'other'], [2, '2026-10-22', 'other']] as [$plant, $date, $category]) {
            DB::table('mm_plant_holidays')->insert(['plant_id' => $plant, 'holiday_date' => $date, 'category' => $category, 'name' => 'Plant holiday']);
        }
        $holidayReport = $service->generate($params + ['employee_id' => 1, 'attendance_status' => 'holiday']);
        $this->assertSame(['2026-10-21', '2026-10-25'], $holidayReport['transactions']->pluck('date')->all());
        $this->assertSame(['Holiday', 'Holiday'], $holidayReport['transactions']->pluck('status_label')->all());
        $this->assertSame(['', ''], $holidayReport['transactions']->pluck('check_in')->all());
        $this->assertSame(3, $service->generate($params)['totals']['holiday']);
        $this->assertSame(2, $service->generate($params + ['attendance_status' => 'weekoff'])['totals']['weekoff']);
        $this->assertDatabaseCount('mm_attendances', 2);
    }

    public function test_no_shift_accepts_own_check_in_time_and_reports_user_and_schedule(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => null, 'shift_end_time' => null]);
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()
            ->assertJsonPath('data.user.id', 1)->assertJsonPath('data.accepts_check_in_time', true)
            ->assertJsonPath('data.scheduled_start', null)->assertJsonPath('data.shift', null);
        $id = $this->postJson('/api/mobile/v1/attendances/check-in', ['check_in' => '2026-10-21 08:15:00'])->assertCreated()
            ->assertJsonPath('data.user_id', 1)->assertJsonPath('data.check_in', '2026-10-21 08:15:00')->json('data.id');
        $this->postJson('/api/mobile/v1/attendances/check-in', ['check_in' => '2026-10-21 08:30:00'])->assertOk()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.check_in', '2026-10-21 08:15:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()->assertJsonPath('data.worked_hours', '0.75');
        $this->getJson('/api/mobile/v1/attendances')->assertOk()->assertJsonPath('user.id', 1)
            ->assertJsonPath('data.data.0.user_id', 1)->assertJsonPath('data.total', 1);
    }

    public function test_no_shift_rejects_future_previous_day_and_malformed_check_in(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => null, 'shift_end_time' => null]);
        foreach (['2026-10-21 09:00:01', '2026-10-20 23:00:00', '09:00', '2026-02-30 08:00:00'] as $time) {
            $this->postJson('/api/mobile/v1/attendances/check-in', ['check_in' => $time])->assertUnprocessable()->assertJsonValidationErrors('check_in');
        }
        $this->assertSame(0, Attendance::count());
    }

    public function test_configured_shift_is_exposed_and_prevents_client_timestamp_override(): void
    {
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()
            ->assertJsonPath('data.accepts_check_in_time', false)->assertJsonPath('data.scheduled_start', '2026-10-21 09:00:00')
            ->assertJsonPath('data.scheduled_end', '2026-10-21 17:00:00');
        $this->postJson('/api/mobile/v1/attendances/check-in', ['check_in' => '2026-10-21 08:00:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('check_in');
    }

    public function test_main_app_can_only_punch_and_read_own_attendance_without_sales_otp_grant(): void
    {
        $token = User::findOrFail(1)->createToken('main-mobile', ['*'])->plainTextToken;
        DB::table('mm_users')->where('id', 1)->update(['is_otp_enabled' => 0]);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$token]);
        $this->getJson('/api/mobile/attendances/current')->assertOk()->assertJsonPath('data.user.id', 1);
        $id = $this->postJson('/api/mobile/attendances/check-in')->assertCreated()->assertJsonPath('data.user_id', 1)->json('data.id');
        $foreignId = DB::table('mm_attendances')->insertGetId(['plant_id' => 1, 'personnel_id' => 2, 'attendance_date' => '2026-10-21', 'status' => 'present', 'check_in' => '2026-10-21 09:00:00', 'source' => 'mobile']);
        $this->getJson('/api/mobile/attendances')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/mobile/attendances/'.$foreignId)->assertNotFound();
        $this->postJson('/api/mobile/attendances/'.$foreignId.'/check-out')->assertNotFound();
        $this->at('2026-10-21 17:00:00');
        $this->postJson('/api/mobile/attendances/'.$id.'/check-out')->assertOk()->assertJsonPath('data.worked_hours', '8.00');
        $this->withHeaders(['X-Plant-Id' => '2'])->getJson('/api/mobile/attendances')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/mobile/attendances')->assertUnauthorized();
    }

    public function test_check_in_out_and_retries_preserve_server_timestamps_and_calculations(): void
    {
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()->assertJsonPath('data.attendance', null);
        $response = $this->postJson('/api/mobile/v1/attendances/check-in', ['notes' => 'Starting work'])->assertCreated()
            ->assertJsonPath('data.check_in', '2026-10-21 09:00:00')->assertJsonPath('data.worked_hours', '0.00');
        $id = $response->json('data.id');
        $this->at('2026-10-21 10:00:00');
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertOk()->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.check_in', '2026-10-21 09:00:00');
        $this->at('2026-10-21 18:30:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.worked_hours', '9.50')->assertJsonPath('data.overtime_hours', '1.50')->assertJsonPath('data.is_open', false);
        $this->at('2026-10-21 19:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()->assertJsonPath('data.check_out', '2026-10-21 18:30:00');
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, Attendance::count());
        $this->getJson('/api/mobile/v1/attendances?from_date=2026-10-21&to_date=2026-10-21')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/mobile/v1/attendances?to_date=2026-10-20')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_shift_assignment_grace_and_existing_shift_settings_are_used(): void
    {
        $shift = DB::table('mm_shifts')->insertGetId(['shift_name' => 'Day', 'start_time' => '09:00:00', 'end_time' => '17:00:00', 'grace_time' => '00:10:00', 'working_hours' => 8]);
        DB::table('mm_employee_shifts')->insert(['personnel_id' => 1, 'shift_id' => $shift, 'effective_from' => '2026-10-01', 'effective_to' => '2026-10-31']);
        $this->at('2026-10-21 09:10:00');
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->assertJsonPath('data.is_late', false)->json('data.id');
        DB::table('mm_shifts')->where('id', $shift)->update(['start_time' => '10:00:00', 'end_time' => '19:00:00', 'working_hours' => 9]);
        $this->at('2026-10-21 16:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.is_early_departure', true)->assertJsonPath('data.worked_hours', '6.83')->assertJsonPath('data.scheduled_hours', '9.00');
    }

    public function test_overnight_and_after_midnight_arrival_use_shift_start_date(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => '22:00:00', 'shift_end_time' => '06:00:00']);
        $this->at('2026-10-22 00:30:00');
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()
            ->assertJsonPath('data.attendance_date', '2026-10-21')->assertJsonPath('data.late_hours', '2.50')->json('data.id');
        $this->at('2026-10-22 05:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.worked_hours', '4.50')->assertJsonPath('data.is_early_departure', true);
    }

    public function test_forged_fields_foreign_records_and_invalid_requests_are_rejected(): void
    {
        foreach (['personnel_id' => 2, 'plant_id' => 2, 'check_in' => '2020-01-01', 'worked_hours' => 99, 'status' => 'holiday'] as $field => $value) {
            $this->postJson('/api/mobile/v1/attendances/check-in', [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $foreignId = DB::table('mm_attendances')->insertGetId(['plant_id' => 1, 'personnel_id' => 2, 'attendance_date' => '2026-10-21', 'status' => 'present', 'check_in' => '2026-10-21 09:00:00', 'source' => 'mobile']);
        $this->postJson('/api/mobile/v1/attendances/'.$foreignId.'/check-out')->assertNotFound();
        $this->getJson('/api/mobile/v1/attendances/'.$foreignId)->assertNotFound();
        $this->getJson('/api/mobile/v1/attendances')->assertOk()->assertJsonPath('data.total', 0);
        $this->postJson('/api/mobile/v1/attendances/99999/check-out')->assertNotFound();
        $this->getJson('/api/mobile/v1/attendances?from_date=2026-10-22&to_date=2026-10-21')->assertUnprocessable();
        $this->getJson('/api/mobile/v1/attendances?per_page=101')->assertUnprocessable();
        $this->withHeaders(['X-Plant-Id' => '2'])->postJson('/api/mobile/v1/attendances/check-in')->assertForbidden();
    }

    public function test_mobile_access_allows_attendance_without_hr_status_or_employment_date_restrictions(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['status' => 'inactive', 'joining_date' => '2026-10-22', 'exit_date' => '2026-10-20']);
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->assertJsonPath('data.personnel_id', 1)->json('data.id');
        $this->at('2026-10-21 17:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk();
        $this->assertSame('inactive', DB::table('mm_personnels')->where('id', 1)->value('status'));
        $this->assertSame('2026-10-22', DB::table('mm_personnels')->where('id', 1)->value('joining_date'));
    }

    public function test_user_without_personnel_can_read_empty_history_then_check_in_and_out(): void
    {
        DB::table('mm_personnels')->where('id', 1)->delete();
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()->assertJsonPath('data.attendance', null);
        $this->getJson('/api/mobile/v1/attendances')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/mobile/v1/attendances/999')->assertNotFound();
        $this->postJson('/api/mobile/v1/attendances/999/check-out')->assertNotFound();
        $this->assertSame(0, DB::table('mm_personnels')->where('user_id', 1)->count());
        $response = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->assertJsonPath('data.is_late', false);
        $personnelId = $response->json('data.personnel_id');
        $attendanceId = $response->json('data.id');
        $profile = DB::table('mm_personnels')->where('id', $personnelId)->first();
        $this->assertEquals(1, $profile->user_id);
        $this->assertEquals(1, $profile->plant_id);
        $this->assertSame('Employee 1', $profile->first_name);
        $this->assertNotEmpty($profile->employee_code);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertOk()->assertJsonPath('data.personnel_id', $personnelId);
        $this->assertSame(1, DB::table('mm_personnels')->where('user_id', 1)->count());
        $this->at('2026-10-21 10:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$attendanceId.'/check-out')->assertOk()->assertJsonPath('data.worked_hours', '1.00');
    }

    public function test_deleted_personnel_is_not_restored_and_legacy_duplicates_use_stable_mapping(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['deleted_at' => now()]);
        DB::table('mm_personnels')->insert(['id' => 3, 'user_id' => 1, 'plant_id' => 1, 'status' => 'active']);
        DB::table('mm_personnels')->insert(['id' => 4, 'user_id' => 1, 'plant_id' => 1, 'status' => 'active']);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->assertJsonPath('data.personnel_id', 3);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertOk()->assertJsonPath('data.personnel_id', 3);
        $this->assertNotNull(DB::table('mm_personnels')->where('id', 1)->value('deleted_at'));
        $this->assertSame(3, DB::table('mm_personnels')->where('user_id', 1)->count());
    }

    public function test_provisioning_is_plant_scoped_and_rolls_back_when_payroll_blocks_check_in(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['plant_id' => 2]);
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()->assertJsonPath('data.attendance', null);
        DB::table('mm_payroll_periods')->insert(['plant_id' => 1, 'from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'status' => 'locked']);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertConflict();
        $this->assertSame(0, DB::table('mm_personnels')->where('user_id', 1)->where('plant_id', 1)->count());
        $this->assertEquals(2, DB::table('mm_personnels')->where('id', 1)->value('plant_id'));
    }

    public function test_granted_user_without_role_or_personnel_can_punch_and_deleted_profiles_are_preserved(): void
    {
        DB::table('mm_entity_users')->where('user_id', 1)->update(['role_id' => null]);
        DB::table('mm_personnels')->where('id', 1)->update(['deleted_at' => now()]);
        $this->app['auth']->forgetGuards();
        $response = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated();
        $personnelId = $response->json('data.personnel_id');
        $this->assertNotEquals(1, $personnelId);
        $this->assertNotNull(DB::table('mm_personnels')->where('id', 1)->value('deleted_at'));
        $this->assertNull(DB::table('mm_entity_users')->where('user_id', 1)->value('role_id'));
        $this->at('2026-10-21 10:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$response->json('data.id').'/check-out')->assertOk()->assertJsonPath('data.worked_hours', '1.00');
    }

    public function test_revoked_mobile_user_without_personnel_cannot_provision_a_profile(): void
    {
        DB::table('mm_personnels')->where('id', 1)->delete();
        DB::table('mm_users')->where('id', 1)->update(['is_otp_enabled' => 0]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertForbidden();
        $this->assertSame(0, DB::table('mm_personnels')->where('user_id', 1)->count());
    }

    public function test_manual_and_soft_deleted_records_are_not_overwritten(): void
    {
        $id = DB::table('mm_attendances')->insertGetId(['plant_id' => 1, 'personnel_id' => 1, 'attendance_date' => '2026-10-21', 'status' => 'absent', 'source' => 'manual']);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertConflict();
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertConflict();
        DB::table('mm_attendances')->where('id', $id)->update(['deleted_at' => now()]);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertConflict();
        $this->assertSame('absent', DB::table('mm_attendances')->where('id', $id)->value('status'));
    }

    public function test_stale_open_session_and_backward_clock_require_correction(): void
    {
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->at('2026-10-21 08:59:59');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertUnprocessable();
        $this->at('2026-10-22 09:00:01');
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertUnprocessable();
        $this->assertNull(Attendance::findOrFail($id)->check_out);
    }

    public function test_no_shift_and_zero_duration_are_supported(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => null, 'shift_end_time' => null]);
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.worked_hours', '0.00')->assertJsonPath('data.is_late', false)->assertJsonPath('data.overtime_hours', '0.00');
    }

    public function test_locked_payroll_blocks_new_and_open_attendance_but_not_reading(): void
    {
        $periodId = DB::table('mm_payroll_periods')->insertGetId(['plant_id' => 1, 'from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'status' => 'locked']);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertConflict();
        DB::table('mm_payroll_periods')->where('id', $periodId)->update(['status' => 'draft']);
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        DB::table('mm_payslips')->insert(['plant_id' => 1, 'personnel_id' => 1, 'payroll_period_id' => $periodId, 'status' => 'draft']);
        $this->at('2026-10-21 17:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertConflict();
        $this->getJson('/api/mobile/v1/attendances/'.$id)->assertOk();
    }

    public function test_existing_database_schema_is_sufficient(): void
    {
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated();
        $this->assertFalse(Schema::hasColumn('mm_attendances', 'scheduled_start'));
        $this->assertSame(1, DB::table('mm_attendances')->count());
    }

    public function test_late_arrival_beyond_grace_counts_full_lateness_and_rounds_only_final_hours(): void
    {
        $shift = DB::table('mm_shifts')->insertGetId(['shift_name' => 'Day', 'start_time' => '09:00:00', 'end_time' => '17:00:00', 'grace_time' => '00:10:00', 'working_hours' => 8]);
        DB::table('mm_employee_shifts')->insert(['personnel_id' => 1, 'shift_id' => $shift, 'effective_from' => '2026-10-01']);
        $this->at('2026-10-21 09:10:01');
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()
            ->assertJsonPath('data.is_late', true)->assertJsonPath('data.late_hours', '0.17')->json('data.id');
        $this->at('2026-10-21 17:10:19');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.worked_hours', '8.01')->assertJsonPath('data.overtime_hours', '0.01');
    }

    public function test_night_shift_early_checkout_before_midnight_matches_web_calculation(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['shift_start_time' => '22:00:00', 'shift_end_time' => '06:00:00']);
        $this->at('2026-10-21 22:00:00');
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->at('2026-10-21 23:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.worked_hours', '1.00')->assertJsonPath('data.is_early_departure', true);
        session(['active_plant_id' => 1]);
        $controller = app(\App\Http\Controllers\AttendanceController::class);
        $method = new \ReflectionMethod($controller, 'calculateAttendanceMetrics');
        $metrics = $method->invoke($controller, 1, '2026-10-21', '2026-10-21 22:00:00', '2026-10-21 23:00:00', 'present');
        $this->assertTrue($metrics['is_early_departure']);
        $this->assertSame(1.0, $metrics['worked_hours']);
        $normalize = new \ReflectionMethod($controller, 'normalizePunchTime');
        $this->assertSame('2026-10-21 09:00:00', $normalize->invoke($controller, '2026-10-21T03:30:00Z', 'present'));
        $this->assertSame('2026-10-21 09:00:00', $normalize->invoke($controller, '2026-10-21 09:00:00', 'present'));
        $this->assertNull($normalize->invoke($controller, '2026-10-21T03:30:00Z', 'absent'));
    }

    public function test_chennai_time_is_stored_and_returned_even_when_entity_and_server_use_other_timezones(): void
    {
        DB::table('mm_entities')->where('id', 1)->update(['time_zone' => 'America/New_York']);
        config(['app.timezone' => 'UTC']);
        Carbon::setTestNow(Carbon::parse('2026-10-20 20:00:00', 'UTC'));
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()
            ->assertJsonPath('data.attendance_date', '2026-10-21')->assertJsonPath('data.timezone', 'Asia/Kolkata')
            ->assertJsonPath('data.check_in', '2026-10-21 01:30:00')->json('data.id');
        $this->assertSame('2026-10-21 01:30:00', DB::table('mm_attendances')->where('id', $id)->value('check_in'));
        $this->getJson('/api/mobile/v1/attendances/current')->assertOk()->assertJsonPath('data.server_time', '2026-10-21 01:30:00');
        Carbon::setTestNow(Carbon::parse('2026-10-20 21:00:00', 'UTC'));
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.check_out', '2026-10-21 02:30:00')->assertJsonPath('data.worked_hours', '1.00');
        $this->assertSame('2026-10-21 02:30:00', DB::table('mm_attendances')->where('id', $id)->value('check_out'));
        $this->assertSame('2026-10-21 01:30:00', Attendance::findOrFail($id)->toArray()['check_in']);
    }

    public function test_partial_shift_configuration_and_hr_status_change_are_rejected(): void
    {
        DB::table('mm_personnels')->where('id', 1)->update(['shift_end_time' => null]);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertUnprocessable()->assertJsonValidationErrors('shift');
        DB::table('mm_personnels')->where('id', 1)->update(['shift_end_time' => '17:00:00']);
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        DB::table('mm_attendances')->where('id', $id)->update(['status' => 'leave']);
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertConflict();
    }

    public function test_expired_or_soft_deleted_shift_assignment_uses_personnel_fallback(): void
    {
        $shift = DB::table('mm_shifts')->insertGetId(['shift_name' => 'Old shift', 'start_time' => '05:00:00', 'end_time' => '13:00:00', 'working_hours' => 8]);
        DB::table('mm_employee_shifts')->insert([
            ['personnel_id' => 1, 'shift_id' => $shift, 'effective_from' => '2026-10-01', 'effective_to' => '2026-10-20', 'deleted_at' => null],
            ['personnel_id' => 1, 'shift_id' => $shift, 'effective_from' => '2026-10-21', 'effective_to' => null, 'deleted_at' => now()],
        ]);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()
            ->assertJsonPath('data.shift_id', null)->assertJsonPath('data.is_late', false)->assertJsonPath('data.scheduled_start', '2026-10-21 09:00:00');
    }

    public function test_device_access_revocation_and_wrong_token_ability_are_enforced(): void
    {
        DB::table('mm_users')->where('id', 1)->update(['is_otp_enabled' => 0]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertForbidden();
        DB::table('mm_users')->where('id', 1)->update(['is_otp_enabled' => 1]);
        $this->app['auth']->forgetGuards();
        $token = User::findOrFail(1)->createToken('other', ['erp-mcp'])->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/mobile/v1/attendances/check-in')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/mobile/v1/attendances')->assertUnauthorized();
    }

    public function test_payroll_rejects_open_mobile_attendance_instead_of_counting_a_full_day(): void
    {
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated();
        $periodId = DB::table('mm_payroll_periods')->insertGetId(['plant_id' => 1, 'from_date' => '2026-10-21', 'to_date' => '2026-10-21', 'status' => 'draft']);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Close or correct open mobile attendance');
        app(\App\Services\PayrollGenerationService::class)->generateForPeriod($periodId, 1, [1]);
    }

    public function test_twenty_four_hour_boundary_and_old_checkout_retry_do_not_close_new_session(): void
    {
        $firstId = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->at('2026-10-22 09:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$firstId.'/check-out')->assertOk()->assertJsonPath('data.worked_hours', '24.00');
        $secondId = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->postJson('/api/mobile/v1/attendances/'.$firstId.'/check-out')->assertOk()->assertJsonPath('data.worked_hours', '24.00');
        $this->assertNotEquals($firstId, $secondId);
        $this->assertNull(Attendance::findOrFail($secondId)->check_out);
    }

    public function test_multiple_open_records_require_hr_review_and_checkout_cannot_forge_time(): void
    {
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out', ['check_out' => '2026-10-21 17:00:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('check_out');
        DB::table('mm_attendances')->insert(['plant_id' => 1, 'personnel_id' => 1, 'attendance_date' => '2026-10-20', 'status' => 'present', 'check_in' => '2026-10-20 09:00:00', 'source' => 'mobile']);
        $this->postJson('/api/mobile/v1/attendances/check-in')->assertConflict();
    }

    public function test_payroll_half_day_status_and_web_absence_are_preserved(): void
    {
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        DB::table('mm_attendances')->where('id', $id)->update(['status' => 'half_day']);
        $this->at('2026-10-21 13:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk()
            ->assertJsonPath('data.status', 'half_day')->assertJsonPath('data.worked_hours', '4.00');
        DB::table('mm_personnels')->where('id', 1)->update(['shift_end_time' => null]);
        session(['active_plant_id' => 1]);
        $controller = app(\App\Http\Controllers\AttendanceController::class);
        $method = new \ReflectionMethod($controller, 'calculateAttendanceMetrics');
        $metrics = $method->invoke($controller, 1, '2026-10-21', null, null, 'absent');
        $this->assertSame(0.0, $metrics['worked_hours']);
        $this->assertFalse($metrics['is_late']);
    }

    private function preparePayrollTables(): void
    {
        Schema::table('mm_personnels', fn (Blueprint $table) => $table->string('employment_type')->default('permanent'));
        (require database_path('migrations/2026_11_13_103300_create_mobile_module_permissions_table.php'))->up();
        (require database_path('migrations/2026_11_13_104811_create_mobile_permissions_table.php'))->up();
        foreach ([
            'mm_employee_salary_structures' => ['personnel_id', 'salary_component_id', 'amount', 'effective_from', 'effective_to'],
            'mm_salary_components' => ['plant_id', 'name', 'type', 'calculation_type', 'default_value'],
            'mm_leave_applications' => ['personnel_id', 'status', 'from_date', 'to_date'],
            'mm_statutory_configs' => ['plant_id', 'code', 'statute_name', 'rules'],
            'mm_payslip_items' => ['payslip_id', 'salary_component_id', 'component_name', 'type', 'amount', 'calculation_source'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        Schema::table('mm_payslips', function (Blueprint $table) {
            foreach (['payslip_no', 'working_days', 'present_days', 'absent_days', 'paid_leave_days', 'gross_salary', 'total_earnings', 'total_deductions', 'net_salary'] as $column) {
                $table->text($column)->nullable();
            }
        });
        DB::table('mm_salary_components')->insert(['id' => 1, 'plant_id' => 1, 'name' => 'Basic', 'type' => 'earning', 'calculation_type' => 'fixed', 'default_value' => 1000]);
        DB::table('mm_employee_salary_structures')->insert(['personnel_id' => 1, 'salary_component_id' => 1, 'amount' => 1000, 'effective_from' => '2026-01-01']);
    }

    public function test_closed_mobile_attendance_on_first_day_is_included_in_generated_payroll(): void
    {
        $this->preparePayrollTables();
        $id = $this->postJson('/api/mobile/v1/attendances/check-in')->assertCreated()->json('data.id');
        $this->at('2026-10-21 17:00:00');
        $this->postJson('/api/mobile/v1/attendances/'.$id.'/check-out')->assertOk();
        $periodId = DB::table('mm_payroll_periods')->insertGetId(['plant_id' => 1, 'from_date' => '2026-10-21', 'to_date' => '2026-10-22', 'status' => 'draft']);
        $this->assertSame(1, app(\App\Services\PayrollGenerationService::class)->generateForPeriod($periodId, 1, [1]));
        $slip = \App\Models\Payslip::withoutGlobalScope('plant_id')->firstOrFail();
        $this->assertSame('1.00', $slip->present_days);
        $this->assertSame('1.00', $slip->absent_days);
        $this->assertSame('500.00', $slip->gross_salary);
    }

    public function test_default_sunday_is_paid_without_absence_or_leave(): void
    {
        $this->preparePayrollTables();
        // An unmarked Sunday is paid even when an unpaid leave application spans it.
        DB::table('mm_leave_applications')->insert([
            'personnel_id' => 1, 'status' => 'approved', 'from_date' => '2026-10-24', 'to_date' => '2026-10-26',
        ]);
        $sundayPeriod = DB::table('mm_payroll_periods')->insertGetId([
            'plant_id' => 1, 'from_date' => '2026-10-25', 'to_date' => '2026-10-25', 'status' => 'draft',
        ]);
        app(\App\Services\PayrollGenerationService::class)->generateForPeriod($sundayPeriod, 1, [1]);
        $sunday = \App\Models\Payslip::withoutGlobalScope('plant_id')->where('payroll_period_id', $sundayPeriod)->firstOrFail();
        $this->assertSame('0.00', $sunday->absent_days);
        $this->assertSame('0.00', $sunday->paid_leave_days);
        $this->assertSame('1000.00', $sunday->gross_salary);
        $this->assertSame('1000.00', $sunday->net_salary);
        DB::table('mm_plant_holidays')->insert(['plant_id' => 1, 'holiday_date' => '2026-10-26', 'category' => 'other', 'name' => 'Plant holiday']);
        DB::table('mm_plant_holidays')->insert(['plant_id' => 1, 'holiday_date' => '2026-10-25', 'category' => 'government', 'name' => 'Sunday holiday']);
        $holidayPeriod = DB::table('mm_payroll_periods')->insertGetId([
            'plant_id' => 1, 'from_date' => '2026-10-25', 'to_date' => '2026-10-26', 'status' => 'draft',
        ]);
        app(\App\Services\PayrollGenerationService::class)->generateForPeriod($holidayPeriod, 1, [1]);
        $holiday = \App\Models\Payslip::withoutGlobalScope('plant_id')->where('payroll_period_id', $holidayPeriod)->firstOrFail();
        $this->assertSame('1000.00', $holiday->gross_salary);
        $this->assertSame('1000.00', $holiday->net_salary);
        $this->assertSame('2.00', $holiday->present_days);
        $this->assertSame('0.00', $holiday->absent_days);
        $this->assertSame('0.00', $holiday->paid_leave_days);
    }
}
