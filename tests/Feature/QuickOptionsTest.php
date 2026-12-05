<?php

namespace Tests\Feature;

use App\Domains\Task\Models\Task;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OperationTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QuickOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole(Role::findOrCreate('admin', 'web'));

        return $u;
    }

    private function coordinator(string $code = 'WELL_TESTING'): User
    {
        $u = User::factory()->create();
        DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => Department::where('code', $code)->value('id'), 'job' => 'coordinator']);

        return $u;
    }

    private function team(User $sup, string $code = 'WELL_TESTING'): OperationTeam
    {
        $dept = Department::where('code', $code)->firstOrFail();
        DepartmentAppointment::updateOrCreate(['user_id' => $sup->id, 'department_id' => $dept->id], ['job' => 'supervisor']);

        return OperationTeam::create(['name' => 'Quick crew', 'department_id' => $dept->id, 'supervisor_id' => $sup->id]);
    }

    public function test_admin_can_appoint_multiple_supervisors_in_the_same_department_without_global_roles(): void
    {
        $admin = $this->admin();
        $one = User::factory()->create();
        $two = User::factory()->create();
        $dept = Department::where('code', 'WELL_TESTING')->firstOrFail();
        $this->actingAs($admin)->get(route('quick_options.create', ['kind' => 'supervisor', 'department_id' => $dept->id]))->assertOk()->assertSee('quick-option-form');
        $response = $this->postJson(route('quick_options.store', 'supervisor'), ['department_id' => $dept->id, 'user_ids' => [$one->id, $two->id]])->assertCreated()->assertJsonCount(2, 'options');
        $this->assertSame($dept->id, $response->json('options.0.meta.department_id'));
        foreach ([$one, $two] as $u) {
            $this->assertTrue($u->supervises('WELL_TESTING'));
            $this->assertSame(0, $u->roles()->count());
        }
        $this->actingAs($this->coordinator())->postJson(route('quick_options.store', 'supervisor'), ['department_id' => $dept->id, 'user_ids' => [$one->id]])->assertForbidden();
    }

    public function test_coordinator_creates_only_an_unprivileged_account_in_an_allowed_department(): void
    {
        $coord = $this->coordinator();
        $dept = Department::where('code', 'WELL_TESTING')->value('id');
        $payload = ['name' => 'New assistant', 'email' => 'new@example.test', 'password' => 'Long-Password-01234', 'password_confirmation' => 'Long-Password-01234', 'department_id' => $dept, 'roles' => ['admin']];
        $response = $this->actingAs($coord)->postJson(route('quick_options.store', 'account'), $payload)->assertCreated();
        $created = User::findOrFail($response->json('option.id'));
        $this->assertSame(0, $created->roles()->count());
        $this->assertSame(0, $created->teamMemberships()->count());
        $this->assertFalse($created->departmentCan('WELL_TESTING', 'record'));
        $payload['email'] = 'foreign@example.test';
        $payload['department_id'] = Department::where('code', 'MPFM')->value('id');
        $this->postJson(route('quick_options.store', 'account'), $payload)->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'foreign@example.test']);
        $this->get(route('quick_options.create', 'department'))->assertForbidden();
    }

    public function test_quick_asset_forms_use_existing_validation_and_permissions(): void
    {
        $this->actingAs($this->admin());
        $field = $this->postJson(route('oil_fields.store'), ['name' => 'Modal field', 'code' => 'MODAL-F', 'environment' => 'onshore', 'status' => 'active'], ['X-Quick-Option' => 'field'])->assertCreated()->json('option.id');
        $tower = $this->postJson(route('towers.store'), ['name' => 'Modal site', 'code' => 'MODAL-T', 'oil_field_id' => $field, 'tower_type' => 'desert_wellsite', 'status' => 'active'], ['X-Quick-Option' => 'tower'])->assertCreated()->json('option.id');
        $this->postJson(route('oil_strings.store'), ['name' => 'Modal well', 'code' => 'MODAL-W', 'tower_id' => $tower, 'status' => 'active'], ['X-Quick-Option' => 'well'])->assertCreated()->assertJsonPath('option.meta.tower_id', (string) $tower);
        $this->postJson(route('oil_fields.store'), ['name' => 'Duplicate code', 'code' => 'MODAL-F', 'status' => 'active'], ['X-Quick-Option' => 'field'])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson(route('oil_fields.store'), ['name' => 'Forbidden', 'code' => 'NO', 'status' => 'active'], ['X-Quick-Option' => 'field'])->assertForbidden();
        $this->get(route('quick_options.create', 'field'))->assertForbidden();
    }

    public function test_quick_team_creation_includes_multiple_operators_and_assistants_atomically(): void
    {
        $coord = $this->coordinator();
        $sup = User::factory()->create();
        $old = $this->team($sup);
        $people = User::factory()->count(3)->create();
        $data = ['name' => 'Created inside select', 'department_id' => $old->department_id, 'supervisor_id' => $sup->id, 'operator_ids' => [$people[0]->id, $people[1]->id], 'assistant_ids' => [$people[2]->id], 'capabilities' => ['view', 'record']];
        $response = $this->actingAs($coord)->postJson(route('quick_options.store', 'team'), $data, ['X-Quick-Option' => 'team'])->assertCreated()->assertJsonCount(3, 'option.meta.members');
        $team = OperationTeam::findOrFail($response->json('option.id'));
        $this->assertSame(3, $team->activeMembers()->count());
        $this->assertSame(1, $team->activeMembers()->where('job', 'assistant_operator')->count());
        $data['name'] = 'Must roll back';
        $data['operator_ids'] = [User::factory()->create()->id, $people[0]->id];
        $data['assistant_ids'] = [];
        $this->postJson(route('quick_options.store', 'team'), $data, ['X-Quick-Option' => 'team'])->assertUnprocessable();
        $this->assertDatabaseMissing('operation_teams', ['name' => 'Must roll back']);
    }

    public function test_bulk_team_membership_rolls_back_if_any_member_is_already_assigned(): void
    {
        $sup = User::factory()->create();
        $team = $this->team($sup);
        $other = $this->team(User::factory()->create());
        $free = User::factory()->create();
        $busy = User::factory()->create();
        $other->members()->create(['user_id' => $busy->id, 'job' => 'operator', 'capabilities' => ['view']]);
        $this->actingAs($sup)->postJson(route('teams.member', $team), ['user_ids' => [$free->id, $busy->id], 'job' => 'operator', 'capabilities' => ['view', 'record']])->assertUnprocessable();
        $this->assertSame(0, $team->activeMembers()->count());
        $second = User::factory()->create();
        $this->postJson(route('teams.member', $team), ['user_ids' => [$free->id, $second->id], 'job' => 'operator', 'capabilities' => ['view', 'record']])->assertRedirect();
        $this->assertSame(2, $team->activeMembers()->count());
    }

    public function test_multi_department_and_status_filters_preserve_scopes_and_form_values(): void
    {
        $actor = $this->coordinator('MPFM');
        DepartmentAppointment::create(['user_id' => $actor->id, 'department_id' => Department::where('code', 'WIRELINE')->value('id'), 'job' => 'coordinator']);
        foreach (['MPFM', 'WIRELINE', 'WELL_TESTING'] as $code) {
            Task::withoutEvents(fn () => Task::create(['title' => 'Visible '.$code, 'department_id' => Department::where('code', $code)->value('id'), 'task_type' => 'plan_task', 'created_by_user_id' => $actor->id, 'state' => 'assigned_to_department', 'priority' => 'normal']));
        }
        $response = $this->actingAs($actor)->get('/coordination?department[]=MPFM&department[]=WIRELINE&status[]=active&status[]=closed')->assertOk()->assertSee('Visible MPFM')->assertSee('Visible WIRELINE')->assertDontSee('Visible WELL_TESTING');
        $this->assertStringContainsString('name="department[]"', $response->getContent());
        $this->getJson('/coordination?status[0][bad]=value')->assertUnprocessable();
        $this->actingAs($this->admin())->get('/oil-fields?status[]=active&status[]=maintenance')->assertOk();
    }

    public function test_lookup_is_bounded_and_supervisors_are_limited_to_the_selected_department(): void
    {
        $coord = $this->coordinator();
        $sup = User::factory()->create();
        $team = $this->team($sup);
        $this->actingAs($coord)->getJson(route('quick_options.options', ['kind' => 'supervisor', 'department_id' => $team->department_id]))->assertOk()->assertJsonPath('options.0.id', (string) $sup->id);
        $this->getJson(route('quick_options.options', ['kind' => 'supervisor', 'department_id' => Department::where('code', 'MPFM')->value('id')]))->assertForbidden();
        $this->actingAs($this->admin());
        User::factory()->count(40)->create();
        $this->getJson(route('quick_options.options','user'))->assertOk()->assertJsonCount(30,'options')->assertJsonPath('more',true);
        $this->get(route('quick_options.create','unit'))->assertOk()->assertSee('Test separator');
    }
}
