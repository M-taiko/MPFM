<?php

namespace Tests\Feature;

use App\Models\MPFMOperationalPlan;
use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\Tower;
use App\Models\User;
use App\Models\WellTest;
use App\Services\MPFMTestService;
use App\Services\PrivateTestLogs;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SecurityBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Real foundational migrations, isolated from legacy MySQL-only backfill migrations.
        foreach (['0001_01_01_000000_create_users_table.php', '2025_12_18_045950_create_permission_tables.php', '2025_01_15_000001_create_oil_fields_table.php', '2025_01_15_000002_create_towers_table.php', '2025_01_15_000003_create_oil_strings_table.php', '2025_01_15_000004_create_mpfm_operational_plans_table.php', '2025_01_15_000005_create_mpfm_tests_table.php', '2025_12_18_052236_create_well_tests_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_02_000001_create_execution_platform.php'))->up();
        Schema::table('mpfm_tests', function (Blueprint $t) {
            $t->unsignedBigInteger('well_test_id')->nullable();
            $t->string('log_file_path')->nullable();
        });
        Schema::table('well_tests', function (Blueprint $t) {
            $t->string('operator')->nullable();
            $t->date('test_date')->nullable();
            $t->string('test_type')->nullable();
            $t->string('log_file_path')->nullable();
        });
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->boolean('is_active')->default(true);
            $t->softDeletes();
        });
        Schema::create('department_appointments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('department_id');
            $t->string('job');
        });
        Schema::create('operation_teams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('equipment_package_id')->nullable();
            $t->unsignedBigInteger('department_id');
        });
        (require database_path('migrations/2026_12_10_000001_create_package_operations_foundation.php'))->up();
        Schema::create('operation_team_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('operation_team_id');
            $t->json('capabilities');
            $t->timestamp('released_at')->nullable();
        });
    }

    private function user(?string $role = null): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }

        return $user;
    }

    private function payload(User $user): array
    {
        $field = OilField::create(['name' => 'Field', 'code' => 'F']);
        $tower = Tower::create(['name' => 'Tower', 'code' => 'T', 'oil_field_id' => $field->id]);
        $well = OilString::create(['name' => 'Well', 'code' => 'W', 'tower_id' => $tower->id]);

        return ['user_id' => $user->id, 'oil_field_id' => $field->id, 'tower_id' => $tower->id, 'oil_string_id' => $well->id, 'test_date' => '2026-12-02', 'shift' => 'morning', 'oil_rate' => 100, 'gas_rate' => 1, 'water_cut' => 20, 'status' => 'draft'];
    }

    public function test_report_workspace_limits_operators_to_their_own_tests_and_rejects_global_ajax_summaries(): void
    {
        $operator = $this->user('mpfm_operator');
        $other = $this->user('mpfm_operator');
        $base = $this->payload($operator);
        $own = MPFMTest::create($base);
        MPFMTest::create(array_replace($base, ['user_id' => $other->id]));
        $this->actingAs($operator)->get('/reports')->assertOk()->assertViewHas('tests', fn ($tests) => $tests->total() === 1 && $tests->first()->id === $own->id);
        $this->get('/reports?end_date=2026-12-03')->assertOk();
        $this->get('/reports?user_id='.$other->id)->assertOk()->assertViewHas('tests', fn ($tests) => $tests->total() === 0);
        $this->get('/reports/operator-performance', ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    }

    public function test_archive_comparison_route_is_not_shadowed_by_the_test_detail_route(): void
    {
        $request = Request::create('/well-tests/compare', 'GET');
        $this->assertSame('well_tests.compare', app('router')->getRoutes()->match($request)->getName());
    }

    public function test_database_is_memory_only_and_named_operational_connections_are_unavailable(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
    }

    public function test_guests_cannot_read_or_mutate_old_or_new_test_endpoints(): void
    {
        foreach (['/well-tests', '/well-tests/create', '/mpfm-plans', '/mpfm-tests', '/upload'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        foreach (['/well-tests', '/mpfm-plans', '/mpfm-tests', '/tests/store'] as $url) {
            $this->post($url, [])->assertRedirect('/login');
        }
    }

    public function test_unprivileged_account_cannot_browse_or_delete_tests(): void
    {
        $owner = $this->user('mpfm_operator');
        $test = MPFMTest::create($this->payload($owner));
        $this->actingAs($this->user());
        $this->get('/mpfm-tests')->assertForbidden();
        $this->get('/mpfm-tests/'.$test->id)->assertForbidden();
        $this->get('/mpfm-tests/'.$test->id.'/download-log')->assertForbidden();
        $this->delete('/mpfm-tests/'.$test->id)->assertForbidden();
        $this->assertNull($test->fresh()->deleted_at);
    }

    public function test_operators_cannot_read_edit_delete_or_download_another_operators_test(): void
    {
        $owner = $this->user('mpfm_operator');
        $test = MPFMTest::create($this->payload($owner));
        $this->actingAs($this->user('mpfm_operator'));
        foreach (['', '/edit', '/download-log', '/history'] as $suffix) {
            $this->get('/mpfm-tests/'.$test->id.$suffix)->assertForbidden();
        }
        $this->post('/mpfm-tests/'.$test->id.'/revalidate')->assertForbidden();
        $this->delete('/mpfm-tests/'.$test->id)->assertForbidden();
        $this->get('/mpfm-tests/string-analysis/'.$test->oil_string_id)->assertForbidden();
    }

    public function test_office_can_read_but_cannot_modify_and_operator_can_read_their_own(): void
    {
        $owner = $this->user('mpfm_operator');
        $test = MPFMTest::create($this->payload($owner));
        $office = $this->user('head_office');
        $this->assertTrue(Gate::forUser($office)->allows('view', $test));
        $this->assertFalse(Gate::forUser($office)->allows('update', $test));
        $this->assertFalse(Gate::forUser($office)->allows('delete', $test));
        $this->assertTrue(Gate::forUser($owner)->allows('view', $test));
        $this->actingAs($owner)->get('/mpfm-tests/'.$test->id.'/download-log')->assertRedirect();
        $this->actingAs($office)->get('/well-tests')->assertOk();
        $this->actingAs($office)->get('/mpfm-tests')->assertOk();
        $this->assertTrue(Gate::forUser($this->user('mpfm_supervisor'))->allows('delete', $test));
    }

    public function test_archive_access_and_list_scope_match_linked_mpfm_ownership(): void
    {
        $owner = $this->user('mpfm_operator');
        $archive = WellTest::create(['client' => 'Client', 'field' => 'Field', 'well' => 'Well', 'filename' => 'log.txt']);
        MPFMTest::create($this->payload($owner) + ['well_test_id' => $archive->id]);
        $other = $this->user('mpfm_operator');
        $this->assertSame(1, WellTest::accessibleTo($owner)->count());
        $this->assertSame(0, WellTest::accessibleTo($other)->count());
        $this->actingAs($other)->get('/well-tests/'.$archive->id)->assertForbidden();
        $this->actingAs($owner)->put('/well-tests/'.$archive->id, [])->assertForbidden();
        $this->actingAs($owner)->delete('/well-tests/'.$archive->id)->assertForbidden();
        $this->actingAs($other)->get('/mpfm-plans')->assertForbidden();
    }

    public function test_dsl_viewer_role_does_not_implicitly_grant_mpfm_access(): void
    {
        $this->actingAs($this->user('dsl'))->get('/mpfm-tests')->assertForbidden();
    }

    public function test_measurement_request_and_service_cannot_set_approval_status(): void
    {
        $admin = $this->user('admin');
        $payload = $this->payload($admin);
        $this->actingAs($admin)->postJson('/mpfm-tests', array_merge($payload, ['status' => 'approved']))->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(0, MPFMTest::count());
        $test = app(MPFMTestService::class)->createOrUpdate($payload);
        $this->putJson('/mpfm-tests/'.$test->id, array_merge($payload, ['status' => 'approved']))->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('draft', $test->fresh()->status);
        try {
            app(MPFMTestService::class)->createOrUpdate(['status' => 'approved']);
            $this->fail('Service accepted approval.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_supervisor_can_save_and_submit_but_reviewed_measurements_are_immutable(): void
    {
        $supervisor = $this->user('mpfm_supervisor');
        $payload = $this->payload($supervisor);
        $this->actingAs($supervisor)->post('/mpfm-tests', $payload)->assertRedirect();
        $test = MPFMTest::firstOrFail();
        $this->get('/mpfm-tests/'.$test->id.'/edit')->assertOk()->assertSee('Submit for review')->assertDontSee('id="st_approved"', false);
        $this->assertEquals(10000, $test->calculated_kpis['gor']);
        $this->put('/mpfm-tests/'.$test->id, array_merge($payload, ['status' => 'submitted']))->assertRedirect();
        $this->putJson('/mpfm-tests/'.$test->id, array_merge($payload, ['oil_rate' => 999]))->assertForbidden();
        try {
            app(MPFMTestService::class)->createOrUpdate(['oil_rate' => 999], $test->fresh());
            $this->fail('Service allowed reviewed measurements to change.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->assertSame('100.00', $test->fresh()->oil_rate);
    }

    public function test_assigned_operator_can_save_for_their_assigned_assets(): void
    {
        $operator = $this->user('mpfm_operator');
        $payload = $this->payload($operator);
        MPFMOperationalPlan::create(['created_by' => $operator->id, 'assigned_user_id' => $operator->id, 'oil_field_id' => $payload['oil_field_id'], 'tower_id' => $payload['tower_id'], 'name' => 'Assigned plan', 'plan_date' => '2026-12-02', 'status' => 'active', 'assigned_oil_string_ids' => [$payload['oil_string_id']]]);
        $this->actingAs($operator)->post('/mpfm-tests', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, MPFMTest::count());
        $this->assertSame($operator->id, MPFMTest::firstOrFail()->user_id);
    }

    public function test_asset_hierarchy_cannot_be_forged(): void
    {
        $admin = $this->user('admin');
        $payload = $this->payload($admin);
        $other = OilField::create(['name' => 'Other', 'code' => 'OTHER']);
        $this->actingAs($admin)->postJson('/mpfm-tests', array_merge($payload, ['oil_field_id' => $other->id]))->assertUnprocessable()->assertJsonValidationErrors('tower_id');
    }

    public function test_saved_upload_path_must_belong_to_the_current_session(): void
    {
        $this->actingAs($this->user('mpfm_operator'))->post('/tests/store', ['summary' => '{}', 'averages' => '{}', 'parsed_data' => '{}', 'temp_file_path' => 'temp/another-user.log', 'filename' => 'another-user.log'])->assertForbidden();
    }

    public function test_login_is_rate_limited_and_public_signup_is_closed_by_default(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
        $this->postJson('/login', ['email' => ['invalid'], 'password' => 'bad'])->assertUnprocessable();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'missing@example.test', 'password' => 'bad'])->assertRedirect();
        }
        $this->post('/login', ['email' => 'missing@example.test', 'password' => 'bad'])->assertStatus(429);
    }

    public function test_private_log_paths_reject_traversal(): void
    {
        $this->expectException(HttpException::class);
        app(PrivateTestLogs::class)->path('../.env');
    }

    public function test_sla_monitor_is_registered_in_the_active_scheduler(): void
    {
        $events = collect(app(Schedule::class)->events());
        $this->assertTrue($events->contains(fn ($event) => str_contains($event->command ?? '', 'sla:check') && $event->expression === '*/15 * * * *'));
    }
}
