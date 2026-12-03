<?php

namespace Tests\Feature;

use App\Domains\Task\Models\Task;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\MonthlyPlan;
use App\Models\MPFMOperationalPlan;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\OperationReservation;
use App\Models\PlanTask;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MyWorkTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'operator'): User
    {
        $u = User::factory()->create();
        $u->assignRole(Role::findOrCreate($role, 'web'));

        return $u;
    }

    private function assets(): array
    {
        $field = OilField::create(['name' => 'Work field', 'code' => 'WF']);
        $tower = Tower::create(['name' => 'Work site', 'code' => 'WS', 'oil_field_id' => $field->id]);
        $well = OilString::create(['name' => 'Assigned well', 'code' => 'AW', 'tower_id' => $tower->id]);

        return [$field, $tower, $well];
    }

    private function task(User $u, string $code, string $title, array $extra = []): Task
    {
        Department::firstOrCreate(['code' => $code], ['name' => $code, 'is_active' => true]);

        return Task::withoutEvents(fn () => Task::create(array_replace(['title' => $title, 'department_id' => Department::where('code', $code)->value('id'), 'task_type' => strtolower($code), 'created_by_user_id' => $u->id, 'assigned_to_user_id' => $u->id, 'state' => 'assigned_to_department', 'priority' => 'normal', 'expected_completion_at' => today()], $extra)));
    }

    public function test_personal_queue_includes_cross_department_direct_and_pivot_assignments_without_search_leaks(): void
    {
        $u = $this->user();
        $other = $this->user();
        [$f,$t,$well] = $this->assets();
        $first = $this->task($u, 'MPFM', 'My MPFM task', ['oil_string_id' => $well->id, 'tower_id' => $t->id]);
        $this->task($u, 'WIRELINE', 'My Wireline task');
        $pivot = $this->task($other, 'PRODUCTION', 'My shared task');
        $pivot->operators()->attach($u->id);
        $this->task($other, 'MPFM', 'Foreign private work', ['description' => 'My MPFM task']);
        $this->actingAs($u)->get('/my-work')->assertOk()->assertViewHas('items', fn ($rows) => $rows->total() === 3)->assertDontSee('Foreign private work');
        $this->get('/my-work?q=Foreign')->assertOk()->assertViewHas('items', fn ($rows) => $rows->total() === 0);
        $this->get('/my-work?department=WIRELINE')->assertOk()->assertViewHas('items', fn ($rows) => $rows->total() === 1);
        $this->get('/tasks?search=My%20MPFM%20task')->assertOk()->assertDontSee('Foreign private work');
        $this->assertTrue(Gate::forUser($u)->allows('view', $first));
        $this->assertSame('assigned_to_department', $first->fresh()->state->value);
    }

    public function test_multiple_supervised_departments_are_a_separate_scope_and_cannot_be_requested_by_operators(): void
    {
        $sup = $this->user('supervisor');
        $op = $this->user();
        foreach (['MPFM', 'WIRELINE'] as $code) {
            DepartmentAppointment::create(['user_id' => $sup->id, 'department_id' => Department::where('code', $code)->value('id'), 'job' => 'supervisor']);
        }
        $task = $this->task($op, 'MPFM', 'MPFM team assignment');
        $this->task($op, 'WIRELINE', 'Wireline team assignment');
        $this->task($op, 'PRODUCTION', 'Foreign department assignment');
        $this->actingAs($sup)->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $this->get('/my-work?scope=team')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 2)->assertDontSee('Foreign department assignment');
        $this->assertTrue(Gate::forUser($sup)->allows('view', $task));
        $this->actingAs($op)->get('/my-work?scope=team')->assertForbidden();
    }

    public function test_test_supervisor_operator_and_assistant_each_see_the_assigned_well_but_unassigned_users_do_not(): void
    {
        [$field,$tower,$string] = $this->assets();
        $sup = $this->user();
        $op = $this->user();
        $assistant = $this->user();
        $other = $this->user();
        $equipment = TestVessel::create(['name' => 'Work unit', 'code' => 'WU', 'oil_field_id' => $field->id, 'status' => 'active']);
        $request = TVTestRequest::create(['oil_field_id' => $field->id, 'tower_id' => $tower->id, 'test_vessel_id' => $equipment->id, 'requested_by_user_id' => $other->id, 'test_date' => today(), 'shift' => 'morning', 'status' => 'open']);
        $well = $request->wells()->create(['oil_string_id' => $string->id, 'supervisor_id' => $sup->id, 'operator_id' => $op->id, 'assistant_id' => $assistant->id, 'status' => 'pending']);
        foreach ([$sup, $op, $assistant] as $u) {
            $this->actingAs($u)->get('/my-work?view=wells')->assertOk()->assertViewHas('wells', fn ($p) => $p->total() === 1)->assertViewHas('counts', fn ($c) => $c['today'] === 1);
        }
        $this->actingAs($other)->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $request->delete();
        $this->actingAs($op)->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
    }

    public function test_assigned_plan_json_wells_and_task_share_one_well_card_with_accurate_unpaginated_totals(): void
    {
        [$field,$tower,$well] = $this->assets();
        $u = $this->user('mpfm_operator');
        $other = $this->user('mpfm_supervisor');
        MPFMOperationalPlan::create(['name' => 'Assigned MPFM plan', 'created_by' => $other->id, 'assigned_user_id' => $u->id, 'oil_field_id' => $field->id, 'tower_id' => $tower->id, 'assigned_oil_string_ids' => [$well->id], 'plan_date' => today(), 'status' => 'active']);
        for ($i = 0; $i < 30; $i++) {
            $this->task($u, 'MPFM', 'Task '.$i, ['oil_string_id' => $well->id, 'tower_id' => $tower->id]);
        }
        $this->actingAs($u)->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 31 && $p->count() === 25)->assertViewHas('counts', fn ($c) => $c['active'] === 31 && $c['wells'] === 1)->assertViewHas('wells', fn ($p) => $p->total() === 1 && (int) $p->first()->assignments === 31);
        $this->get('/my-work?work_page=2')->assertOk()->assertViewHas('items', fn ($p) => $p->count() === 6);
    }

    public function test_closed_and_ended_work_is_not_counted_overdue_and_booking_creator_is_not_an_assignee(): void
    {
        $u = $this->user();
        $other = $this->user();
        $this->task($u, 'MPFM', 'Overdue task', ['expected_completion_at' => today()->subDays(2)]);
        $this->task($u, 'MPFM', 'Completed task', ['state' => 'completed', 'expected_completion_at' => today()->subDays(2)]);
        OperationReservation::create(['user_id' => $other->id, 'operator_id' => $u->id, 'department_id' => Department::where('code', 'MPFM')->value('id'), 'title' => 'Past booking', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay(), 'status' => 'confirmed']);
        $this->actingAs($u)->get('/my-work?status=overdue')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1)->assertViewHas('counts', fn ($c) => $c['overdue'] === 1);
        $this->get('/my-work?status=closed')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 2);
        $this->actingAs($other)->get('/my-work?status=all')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
    }

    public function test_legacy_direct_and_pivot_assignments_are_supported_and_reassignment_removes_access(): void
    {
        $op = $this->user();
        $other = $this->user();
        $plan = MonthlyPlan::factory()->create();
        $base = ['monthly_plan_id' => $plan->id, 'department_id' => Department::where('code', 'MPFM')->value('id'), 'sno' => 1, 'well_number' => '100', 'string_number' => '1', 'well_full_name' => 'Legacy assigned well', 'state' => 'draft', 'scheduled_date' => today()];
        $task = PlanTask::withoutEvents(fn () => PlanTask::create($base + ['assigned_operator_id' => $op->id]));
        $this->actingAs($op)->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1);
        $this->get(route('my_work.legacy', $task))->assertOk();
        $task->update(['assigned_operator_id' => $other->id]);
        $this->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $this->get(route('my_work.legacy', $task))->assertForbidden();
        $task->operators()->attach($op->id);
        $this->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1);
    }

    public function test_well_drilldown_uses_the_well_id_and_cannot_expose_another_users_well(): void
    {
        [$field,$tower,$first] = $this->assets();
        $u = $this->user();
        $other = $this->user();
        $second = OilString::create(['name' => 'Assigned well 10', 'code' => 'AW10', 'tower_id' => $tower->id]);
        $private = OilString::create(['name' => 'Private well', 'code' => 'PRIV', 'tower_id' => $tower->id]);
        $this->task($u, 'MPFM', 'First well job', ['oil_string_id' => $first->id, 'tower_id' => $tower->id]);
        $this->task($u, 'MPFM', 'Second well job', ['oil_string_id' => $second->id, 'tower_id' => $tower->id]);
        $this->task($other, 'MPFM', 'Private well job', ['oil_string_id' => $private->id, 'tower_id' => $tower->id]);
        $this->actingAs($u)->get('/my-work?well_id='.$first->id)->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1 && (int) $p->first()->well_id === $first->id)->assertDontSee('Second well job');
        $this->get('/my-work?well_id='.$private->id)->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0)->assertDontSee('Private well job');
    }

    public function test_login_and_dashboard_land_on_personal_work_and_preserve_intended_deep_links(): void
    {
        $this->get('/my-work')->assertRedirect('/login');
        $u = $this->user();
        $u->update(['password' => 'test-password-123']);
        $this->post('/login', ['email' => $u->email, 'password' => 'test-password-123'])->assertRedirect(route('my_work.index'));
        $this->get('/dashboard?view=admin')->assertRedirect(route('my_work.index'));
        $this->post('/logout');
        $this->withSession(['url.intended' => url('/notifications')])->post('/login',['email' => $u->email, 'password' => 'test-password-123'])->assertRedirect('/notifications');
        $this->actingAs($this->user('admin'))->get('/my-work')->assertOk();
    }
}
