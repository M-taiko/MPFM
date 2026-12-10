<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\CoordinationGrant;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Packages\Services\PackageAccess;
use App\Domains\Packages\Services\PackageRoster;
use App\Domains\Packages\Services\PackageTeams;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OperationTeam;
use App\Models\TestVessel;
use App\Models\User;
use App\Services\CoordinationAccess;
use App\Services\OperationsAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PackageWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00', 'UTC'));
        config(['packages.enabled' => true]);
        if (! Route::has('packages.index')) {
            Route::middleware('web')->group(base_path('routes/packages.php'));
            app('router')->getRoutes()->refreshNameLookups();
            app('router')->getRoutes()->refreshActionLookups();
        }
    }

    private function fixture(): array
    {
        $dept = Department::where('code', 'WELL_TESTING')->firstOrFail();
        $admin = User::factory()->create();
        $sup = User::factory()->create();
        $op = User::factory()->create();
        foreach ([[$admin, 'department_admin'], [$sup, 'supervisor'], [$op, 'operator']] as [$u,$job]) {
            DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $dept->id, 'job' => $job]);
        }$package = EquipmentPackage::create(['department_id' => $dept->id, 'code' => 'WT-ALPHA', 'name' => 'Alpha package']);

        return compact('dept', 'admin', 'sup', 'op', 'package');
    }

    private function assign(array $f, string $who, string $job, ?Carbon $end = null): PackageAssignment
    {
        return app(PackageRoster::class)->assign($f['admin'], $f['package'], $f[$who], $job, now()->subDay(), $end, 'Initial crew assignment');
    }

    public function test_department_admin_can_create_user_but_cannot_create_admin_or_use_another_department(): void
    {
        $f = $this->fixture();
        $payload = ['department_id' => $f['dept']->id, 'name' => 'New crew member', 'email' => 'newcrew@example.test', 'password' => 'Long-Demo-Password123', 'password_confirmation' => 'Long-Demo-Password123', 'job' => 'helper'];
        $this->actingAs($f['admin'])->post(route('packages.people.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $u = User::where('email', $payload['email'])->firstOrFail();
        $this->assertTrue(Hash::check($payload['password'], $u->password));
        $this->assertDatabaseHas('department_appointments', ['user_id' => $u->id, 'department_id' => $f['dept']->id, 'job' => 'helper']);
        $this->postJson(route('packages.people.store'), array_replace($payload, ['email' => 'noadmin@example.test', 'job' => 'department_admin']))->assertForbidden();
        $this->postJson(route('packages.people.store'), array_replace($payload, ['email' => 'outside@example.test', 'department_id' => Department::where('code', 'MPFM')->value('id')]))->assertForbidden();
    }

    public function test_all_workspace_tabs_and_people_render_for_admin(): void
    {
        $f = $this->fixture();
        $this->assign($f, 'sup', 'supervisor');
        $this->assign($f, 'op', 'operator');
        $this->actingAs($f['admin']);
        foreach (['overview', 'crew', 'equipment', 'deployments', 'attendance', 'requests', 'settings'] as $tab) {
            $this->get(route('packages.show', [$f['package'], 'tab' => $tab]))->assertOk()->assertSee('Alpha package');
        }$this->get(route('packages.people'))->assertOk()->assertSee('People & delegation', false);
        $this->get(route('coordination.index', ['tab' => 'teams']))->assertOk()->assertSee('Alpha package');
    }

    public function test_package_roster_projects_team_and_redirects_old_management(): void
    {
        $f = $this->fixture();
        $this->assign($f, 'sup', 'supervisor');
        $a = $this->assign($f, 'op', 'operator');
        $team = $f['package']->team()->firstOrFail();
        $this->assertSame($f['sup']->id, $team->supervisor_id);
        $this->assertSame($f['op']->id, $team->activeMembers()->firstOrFail()->user_id);
        $this->actingAs($f['sup'])->get(route('teams.show', $team))->assertRedirect(route('packages.show', [$f['package']->id, 'tab' => 'crew']));
        $this->post(route('packages.permissions', [$f['package'], $a]), ['capabilities' => ['view', 'simulate']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['view', 'simulate'], $a->fresh()->capabilities);
        $this->assertFalse(app(OperationsAccess::class)->allows($f['op'], 'WELL_TESTING', 'record'));
    }

    public function test_delegation_grants_coordination_without_changing_job_and_revokes_immediately(): void
    {
        $f = $this->fixture();
        $this->assign($f, 'sup', 'supervisor');
        $this->actingAs($f['admin'])->post(route('packages.grants.store'), ['department_id' => $f['dept']->id, 'user_id' => $f['op']->id, 'capabilities' => ['coordinate'], 'starts_at' => now('Asia/Dubai')->subMinute()->format('Y-m-d H:i'), 'ends_at' => now('Asia/Dubai')->addDay()->format('Y-m-d H:i')])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(app(CoordinationAccess::class)->coordinates($f['op'], $f['dept']->id));
        $this->assertSame('operator', $f['op']->appointments()->first()->job);
        $this->actingAs($f['op'])->get('/coordination?tab=teams')->assertOk()->assertSee('Alpha package');
        $grant = CoordinationGrant::firstOrFail();
        $this->actingAs($f['admin'])->post(route('packages.grants.revoke', $grant))->assertRedirect();
        $this->assertFalse(app(CoordinationAccess::class)->coordinates($f['op'], $f['dept']->id));
    }

    public function test_operator_sees_own_package_and_notifications_but_cannot_administer_people(): void
    {
        $f = $this->fixture();
        $this->assign($f, 'op', 'operator');
        $this->assertGreaterThan(0, $f['op']->unreadNotifications()->count());
        $this->actingAs($f['op'])->get('/my-work')->assertOk()->assertSee('Alpha package');
        $this->get('/my-work', ['X-My-Work-Refresh' => '1'])->assertOk()->assertJsonPath('viewer_id', $f['op']->id);
        $this->get(route('packages.people'))->assertForbidden();
        $this->postJson(route('packages.assign', $f['package']), ['user_id' => $f['sup']->id, 'job' => 'supervisor', 'starts_at' => '2026-12-10 12:00', 'reason' => 'No authorization'])->assertForbidden();
    }

    public function test_supervisor_request_appears_for_admin_and_transfer_is_atomic(): void
    {
        $f = $this->fixture();
        $this->assign($f, 'sup', 'supervisor');
        $original = $this->assign($f, 'op', 'operator');
        $target = EquipmentPackage::create(['department_id' => $f['dept']->id, 'code' => 'B', 'name' => 'Beta package']);
        $request = app(PackageRoster::class)->request($f['sup'], $f['package'], ['user_id' => $f['op']->id, 'action' => 'transfer', 'job' => 'operator', 'target_package_id' => $target->id, 'effective_at' => now(), 'reason' => 'Transfer between packages']);
        $this->actingAs($f['admin'])->get('/my-work')->assertOk()->assertSee('Crew requests awaiting your approval');
        app(PackageRoster::class)->decide($f['admin'], $request, true, 'Approved operational transfer');
        $this->assertTrue($original->fresh()->ends_at->equalTo(now()));
        $this->assertDatabaseHas('package_assignments', ['equipment_package_id' => $target->id, 'user_id' => $f['op']->id]);
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_failed_transfer_preserves_source_assignment_and_request(): void
    {
        $f = $this->fixture();
        $this->assign($f, 'sup', 'supervisor');
        $original = $this->assign($f, 'op', 'operator', now()->addDay());
        $target = EquipmentPackage::create(['department_id' => $f['dept']->id, 'code' => 'B', 'name' => 'Beta']);
        PackageAssignment::create(['equipment_package_id' => $target->id, 'user_id' => $f['op']->id, 'job' => 'operator', 'starts_at' => now()->addDays(2), 'ends_at' => null, 'reason' => 'Later booking', 'approved_by' => $f['admin']->id]);
        $request = app(PackageRoster::class)->request($f['sup'], $f['package'], ['user_id' => $f['op']->id, 'action' => 'transfer', 'job' => 'operator', 'target_package_id' => $target->id, 'effective_at' => now(), 'reason' => 'Transfer with collision']);
        try {
            app(PackageRoster::class)->decide($f['admin'], $request, true, 'Check overlap during approval');
            $this->fail('Expected overlap rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user_id', $e->errors());
        }$this->assertTrue($original->fresh()->ends_at->equalTo(now()->addDay()));
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_department_equipment_creation_and_allocation_is_scoped(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin'])->post(route('packages.equipment.create', $f['package']), ['name' => 'Portable gauge', 'code' => 'GAUGE-01', 'equipment_type' => 'general'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('test_vessels', ['code' => 'GAUGE-01', 'department_id' => $f['dept']->id]);
        $this->assertDatabaseCount('package_equipment', 1);
        $this->get(route('packages.show', [$f['package'], 'tab' => 'equipment']))->assertOk()->assertSee('Portable gauge');
        $this->actingAs($f['op'])->postJson(route('packages.equipment.create', $f['package']), ['name' => 'Denied gauge', 'code' => 'GAUGE-02', 'equipment_type' => 'general'])->assertForbidden();
    }

    public function test_department_owned_equipment_and_wireline_workspace_are_scoped(): void
    {
        $f = $this->fixture();
        $other = Department::where('code', 'WIRELINE')->firstOrFail();
        $equipment = TestVessel::create(['name' => 'Other department equipment', 'code' => 'OTHER-EQUIPMENT', 'department_id' => $other->id, 'status' => 'active']);
        $this->actingAs($f['admin'])->get(route('test_vessels.index'))->assertOk()->assertDontSee('Other department equipment');
        $this->get(route('test_vessels.show', $equipment))->assertForbidden();
        $this->get(route('ajax.test_vessels.info', $equipment))->assertForbidden();
        $this->get('/wireline')->assertForbidden();
        DepartmentAppointment::create(['user_id' => $f['admin']->id, 'department_id' => $other->id, 'job' => 'department_admin']);
        $this->get('/wireline')->assertOk();
    }

    public function test_expired_package_permissions_end_before_the_scheduler_updates_the_team(): void {
        $f=$this->fixture();$this->assign($f,'sup','supervisor');$this->assign($f,'op','operator',now()->addHour());
        $this->assertTrue(app(OperationsAccess::class)->allows($f['op'],'WELL_TESTING','record'));
        $this->travel(2)->hours();
        $this->assertTrue($f['package']->team()->firstOrFail()->activeMembers()->where('user_id',$f['op']->id)->exists());
        $this->assertFalse(app(OperationsAccess::class)->allows($f['op'],'WELL_TESTING','record'));
    }

    public function test_package_settings_cannot_deactivate_an_assigned_crew(): void {
        $f=$this->fixture();$this->actingAs($f['admin'])->put(route('packages.update',$f['package']),['name'=>'Renamed package','status'=>'maintenance'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Renamed package',$f['package']->fresh()->name);$this->assign($f,'sup','supervisor');
        $this->putJson(route('packages.update',$f['package']),['name'=>'Renamed package','status'=>'inactive'])->assertUnprocessable();
        $this->assertSame('maintenance',$f['package']->fresh()->status);
    }

    public function test_existing_team_can_be_adopted_without_changing_its_identity(): void
    {
        $f = $this->fixture();
        $root = User::factory()->create();
        $root->assignRole(Role::findOrCreate('super_admin', 'web'));
        $team = OperationTeam::create(['name' => 'Legacy crew', 'department_id' => $f['dept']->id, 'supervisor_id' => $f['sup']->id]);
        $team->members()->create(['user_id' => $f['op']->id, 'job' => 'operator', 'capabilities' => ['view', 'record']]);
        $this->artisan('packages:adopt-teams', ['--actor' => $root->id, '--apply' => true])->assertExitCode(0);
        $team->refresh();
        $this->assertNotNull($team->equipment_package_id);
        $this->assertSame($f['sup']->id, $team->supervisor_id);
        $this->assertSame(1, $team->activeMembers()->count());
        $this->assertSame(2, PackageAssignment::where('equipment_package_id', $team->equipment_package_id)->count());
    }

    public function test_future_crew_is_not_active_until_its_start_and_expires(): void
    {
        $f = $this->fixture();
        app(PackageRoster::class)->assign($f['admin'], $f['package'], $f['sup'], 'supervisor', now()->addDay(), now()->addDays(2), 'Scheduled supervisor');
        $this->assertNull($f['package']->team()->first());
        $this->travel(25)->hours();
        app(PackageTeams::class)->sync($f['package']);
        $this->assertNull($f['package']->team()->firstOrFail()->archived_at);
        $this->travel(24)->hours();
        app(PackageTeams::class)->sync($f['package']);
        $this->assertNotNull($f['package']->team()->firstOrFail()->archived_at);
        $this->assertFalse(app(PackageAccess::class)->allows($f['sup'],$f['package']));
    }
}
