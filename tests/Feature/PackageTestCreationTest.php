<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\CoordinationGrant;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PackageTestCreationTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $job, string $department = 'WELL_TESTING'): User
    {
        $u = User::factory()->create();
        DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => Department::where('code', $department)->value('id'), 'job' => $job]);

        return $u;
    }

    private function fixture(): array
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(8, 0));
        $sup = $this->person('supervisor');
        $admin = $this->person('department_admin');
        $package = EquipmentPackage::create(['department_id' => Department::where('code', 'WELL_TESTING')->value('id'), 'code' => 'WT-PACKAGE', 'name' => 'Complete equipment package']);
        $assignment = $package->assignments()->create(['user_id' => $sup->id, 'job' => 'supervisor', 'starts_at' => '2026-12-10 00:00:00', 'ends_at' => '2026-12-10 12:00:00', 'approved_by' => $admin->id, 'reason' => 'Day crew']);
        $field = OilField::create(['name' => 'Manual field', 'code' => 'MANUAL', 'status' => 'active']);
        $tower = Tower::create(['name' => 'Manual site', 'code' => 'MANUAL', 'oil_field_id' => $field->id, 'status' => 'active']);
        $well = OilString::create(['name' => 'Manual well', 'code' => 'MANUAL', 'tower_id' => $tower->id, 'status' => 'active']);
        $data = ['equipment_package_id' => $package->id, 'test_date' => '2026-12-10', 'test_time' => '12:00', 'shift' => 'morning', 'oil_field_id' => $field->id, 'tower_id' => $tower->id, 'oil_string_id' => $well->id];

        return compact('sup', 'admin', 'package', 'assignment', 'field', 'tower', 'well', 'data');
    }

    public function test_roles_and_department_boundaries(): void
    {
        $f = $this->fixture();
        $root = User::factory()->create();
        $root->assignRole(Role::findOrCreate('super_admin', 'web'));
        foreach ([$root, $f['admin'], $f['sup'], $this->person('coordinator')] as $user) {
            $this->actingAs($user)->get(route('well_testing.create'))->assertOk()->assertSee('Testing package');
            $this->getJson(route('well_testing.package_context', ['test_date' => '2026-12-10', 'test_time' => '12:00']))->assertOk()->assertJsonPath('packages.0.supervisor_id', $f['sup']->id);
            $this->post(route('well_testing.store'), $f['data'])->assertSessionHasNoErrors()->assertRedirect();
        }
        foreach (['operator', 'assistant_operator', 'helper'] as $job) {
            $this->actingAs($this->person($job))->get(route('well_testing.create'))->assertForbidden();
            $this->postJson(route('well_testing.store'), $f['data'])->assertForbidden();
        }
        $this->actingAs($this->person('department_admin', 'MPFM'))->get(route('well_testing.create'))->assertForbidden();
        $foreign = $this->person('supervisor');
        $this->actingAs($foreign)->getJson(route('well_testing.package_context', ['test_date' => '2026-12-10', 'test_time' => '12:00']))->assertJsonCount(0, 'packages');
        $this->postJson(route('well_testing.store'), $f['data'])->assertUnprocessable();
    }

    public function test_delegated_coordinator_is_limited_to_granted_package(): void
    {
        $f = $this->fixture();
        $op = $this->person('operator');
        CoordinationGrant::create(['user_id' => $op->id, 'department_id' => $f['package']->department_id, 'equipment_package_id' => $f['package']->id, 'capabilities' => ['coordinate'], 'starts_at' => now()->subHour(), 'granted_by' => $f['admin']->id]);
        $other = EquipmentPackage::create(['department_id' => $f['package']->department_id, 'code' => 'OTHER', 'name' => 'Other package']);
        $this->actingAs($op)->get(route('well_testing.create'))->assertOk();
        $this->getJson(route('well_testing.package_context', ['test_date' => '2026-12-10', 'test_time' => '12:00']))->assertJsonCount(1, 'packages');
        $this->post(route('well_testing.store'), $f['data'])->assertSessionHasNoErrors();
        $this->get(route('well_testing.show', ['well' => TVTestRequest::latest('id')->first()->wells->first()->id, 'overview' => 1]))->assertOk();
        $this->postJson(route('well_testing.store'), array_replace($f['data'], ['equipment_package_id' => $other->id]))->assertUnprocessable();
    }

    public function test_exact_assignment_boundary_and_stale_preview_are_revalidated(): void
    {
        $f = $this->fixture();
        $next = $this->person('supervisor');
        $f['package']->assignments()->create(['user_id' => $next->id, 'job' => 'supervisor', 'starts_at' => '2026-12-10 12:00:00', 'approved_by' => $f['admin']->id, 'reason' => 'Next crew']);
        $this->actingAs($f['admin'])->getJson(route('well_testing.package_context', ['test_date' => '2026-12-10', 'test_time' => '16:00']))->assertJsonPath('packages.0.supervisor_id', $next->id);
        $this->post(route('well_testing.store'), array_replace($f['data'], ['test_time' => '16:00']))->assertSessionHasNoErrors();
        $this->assertSame($next->id, TVTestRequest::latest('id')->first()->wells->first()->supervisor_id);
        $this->actingAs($f['sup'])->postJson(route('well_testing.store'), array_replace($f['data'], ['test_time' => '16:00']))->assertUnprocessable();
        $f['assignment']->update(['ends_at' => '2026-12-10 07:00:00']);
        $this->actingAs($f['admin'])->postJson(route('well_testing.store'), $f['data'])->assertUnprocessable()->assertJsonValidationErrors('equipment_package_id');
    }

    public function test_server_derives_snapshot_notifies_and_preserves_manual_location(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['sup'])->post(route('well_testing.store'), $f['data'])->assertSessionHasNoErrors();
        $request = TVTestRequest::latest('id')->first();
        $well = $request->wells->first();
        $this->assertNull($request->test_vessel_id);
        $this->assertSame($f['package']->id, $request->equipment_package_id);
        $this->assertSame('2026-12-10 08:00:00', $request->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertSame($f['assignment']->id, $request->package_snapshot['assignment_id']);
        $this->assertSame($f['tower']->id, $request->tower_id);
        $this->assertDatabaseCount('package_deployments', 0);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $f['sup']->id]);
        $this->assertDatabaseHas('user_work_revisions', ['user_id' => $f['sup']->id, 'version' => 1]);
        $f['package']->update(['name' => 'Renamed package']);
        $this->assertSame('Complete equipment package', $request->fresh()->testing_unit_name);
        foreach ([route('well_testing.show', ['well' => $well->id, 'overview' => 1]), route('well_testing.results', $well), route('tv_test_requests.show', $request), route('tv_test_requests.live', $request), route('my_work.index')] as $url) {
            $this->get($url)->assertOk();
        }
        $row = $well->readings()->create(['tv_test_request_id' => $request->id, 'user_id' => $f['sup']->id, 'recorded_at' => now(), 'oil_rate' => 100, 'gas_rate' => 10, 'water_cut' => 5, 'pressure' => 200, 'temperature' => 80, 'source' => 'manual', 'batch_id' => (string) Str::uuid(), 'batch_row' => 0, 'payload_hash' => hash('sha256', 'test-reading')]);
        $this->post(route('well_testing.report', $well), ['reading_ids' => [$row->id]])->assertSessionHasNoErrors();
        $report = $well->fresh()->testVesselTest;
        $this->assertNotNull($report);
        $this->assertSame($request->package_snapshot, $report->package_snapshot);
        $this->get(route('tv_tests.show', $report))->assertOk()->assertSee('Complete equipment package');
        $this->get(route('tv_tests.index'))->assertOk();
        $this->get(route('well_testing.results', $well))->assertOk();
    }

    public function test_invalid_inputs_and_unavailable_roster_do_not_create_tests(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        foreach ([['supervisor_id' => $f['sup']->id], ['test_vessel_id' => 1], ['test_time' => '25:00'], ['test_date' => '2026-02-30'], ['equipment_package_id' => 99999]] as $change) {
            $this->postJson(route('well_testing.store'), array_replace($f['data'], $change))->assertUnprocessable();
        }
        $f['package']->assignments()->create(['user_id' => $this->person('supervisor')->id, 'job' => 'supervisor', 'starts_at' => '2026-12-10', 'approved_by' => $f['admin']->id, 'reason' => 'Invalid overlapping legacy data']);
        $this->postJson(route('well_testing.store'), $f['data'])->assertUnprocessable();
        $this->assertDatabaseCount('tv_test_requests', 0);
    }
}
