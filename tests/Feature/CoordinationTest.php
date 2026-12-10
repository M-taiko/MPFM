<?php

namespace Tests\Feature;

use App\Domains\Task\Models\Task;
use App\Domains\Task\Services\TaskStateMachine;
use App\Enums\TaskState;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\MonthlyPlan;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\OperationReservation;
use App\Models\OperationTeam;
use App\Models\PlanTask;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use App\Models\WorkAssignment;
use App\Notifications\WorkAssignmentChanged;
use App\Services\CoordinationAccess;
use App\Services\OperationsAccess;
use App\Services\OperationsBooking;
use App\Services\WorkAssignmentService;
use App\Services\WorkspaceFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoordinationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $code = 'MPFM'): array
    {
        $dept = Department::where('code', $code)->firstOrFail();
        $coord = User::factory()->create();
        $sup = User::factory()->create();
        DepartmentAppointment::create(['user_id' => $coord->id, 'department_id' => $dept->id, 'job' => 'coordinator']);
        DepartmentAppointment::create(['user_id' => $sup->id, 'department_id' => $dept->id, 'job' => 'supervisor']);
        $team = OperationTeam::create(['name' => 'North crew', 'department_id' => $dept->id, 'supervisor_id' => $sup->id]);
        $op = User::factory()->create(['department_id' => $dept->id]);
        $assistant = User::factory()->create(['department_id' => $dept->id]);
        foreach ([[$op, 'operator'], [$assistant, 'assistant_operator']] as [$u,$job]) {
            $team->members()->create(['user_id' => $u->id, 'job' => $job, 'capabilities' => ['view', 'record']]);
        }
        $task = $this->task($coord, $dept, 'First inspection');

        return compact('dept', 'coord', 'sup', 'team', 'op', 'assistant', 'task');
    }

    private function task(User $u, Department $dept, string $title): Task
    {
        return Task::withoutEvents(fn () => Task::create(['title' => $title, 'task_type' => strtolower($dept->code), 'department_id' => $dept->id, 'created_by_user_id' => $u->id, 'state' => 'submitted_to_surveillance', 'priority' => 'normal', 'expected_completion_at' => now()->addDay()]));
    }

    private function payload(array $f, array $extra = []): array
    {
        return array_replace(['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => 0]], 'team_id' => $f['team']->id, 'member_ids' => [$f['op']->id, $f['assistant']->id], 'primary_operator_id' => $f['op']->id, 'starts_at' => now(config('well_testing.timezone'))->addDay()->format('Y-m-d\TH:i'), 'duration_minutes' => 120, 'reason' => 'Crew handover with safety briefing', 'request_key' => (string) Str::uuid()], $extra);
    }

    private function save(array $f, array $extra = [])
    {
        return $this->actingAs($f['coord'])->postJson(route('coordination.assign'), $this->payload($f, $extra));
    }

    public function test_browser_string_duration_supports_availability_and_assignment(): void
    {
        $f = $this->fixture();
        $payload = $this->payload($f, ['duration_minutes' => '120']);
        $this->actingAs($f['coord'])->getJson(route('coordination.availability', $payload))->assertOk()->assertJsonPath('people.0.available', true);
        $this->post(route('coordination.assign'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        foreach (['sup', 'op', 'assistant'] as $key) {
            $this->assertSame(1, $f[$key]->unreadNotifications()->count());
            $notification = $f[$key]->unreadNotifications()->first();
            $notification->update(['data' => array_replace($notification->data, ['url' => 'http://obsolete.example.test/old/my-work'])]);
            $this->actingAs($f[$key])->get('/notifications')->assertOk()->assertDontSee('obsolete.example.test');
            $this->actingAs($f[$key])->get('/my-work?q=First')->assertOk()->assertSee('First inspection');
        }
    }

    public function test_search_remains_unambiguous_after_assignment_joins(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['coord'])->get('/coordination?q=First')->assertOk()->assertSee('First inspection');
        $this->assertSame('Coordinator', $f['coord']->positionLabel());
        $this->assertSame('Supervisor', $f['sup']->positionLabel());
        $this->assertSame('Operator', $f['op']->positionLabel());
        $this->assertSame('Assistant operator', $f['assistant']->positionLabel());
    }

    public function test_scoped_coordinator_can_render_workspace_and_teams_without_approval_privileges(): void
    {
        $f = $this->fixture();
        $foreign = $this->fixture('WIRELINE');
        $this->actingAs($f['coord']);
        foreach (['tasks', 'teams', 'people', 'history'] as $tab) {
            $this->get('/coordination?tab='.$tab)->assertOk();
        }
        $this->get(route('teams.show', $f['team']))->assertOk()->assertSee('Add a team member');
        $this->get(route('teams.show', $foreign['team']))->assertForbidden();
        $this->get(route('coordination.bulk', ['items' => ['task:'.$f['task']->id]]))->assertOk()->assertSee('Assign your crew');
        $this->getJson(route('coordination.bulk', ['items' => ['task:'.$f['task']->id, 'well_test:bad']]))->assertUnprocessable();
        $this->get(route('coordination.assignment', ['task', $f['task']->id]))->assertOk()->assertSee('Assign your crew');
        $this->assertFalse($f['coord']->supervises('MPFM'));
        $this->assertFalse($f['coord']->hasRole('admin'));
        $this->assertFalse($f['coord']->departmentCan('MPFM', 'record'));
        $this->postJson(route('coordination.assign'), $this->payload($foreign))->assertForbidden();
        $this->actingAs($f['op'])->get('/coordination')->assertForbidden();
    }

    public function test_assignment_is_atomic_idempotent_and_updates_personal_queues(): void
    {
        $f = $this->fixture();
        $data = $this->payload($f);
        $this->actingAs($f['coord'])->postJson(route('coordination.assign'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $assignment = WorkAssignment::firstOrFail();
        $this->assertCount(2, $assignment->members);
        $this->assertCount(2, $f['task']->operators);
        $this->assertSame($f['op']->id, $f['task']->fresh()->assigned_to_user_id);
        $this->assertSame('assigned_to_department', $f['task']->fresh()->state->value);
        $this->postJson(route('coordination.assign'), $data)->assertRedirect();
        $this->assertSame(1, WorkAssignment::count());
        foreach (['op', 'assistant', 'sup'] as $key) {
            $this->actingAs($f[$key])->get('/my-work')->assertOk()->assertSee('First inspection');
        }
        $this->actingAs($f['coord'])->get('/my-work')->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
    }

    public function test_bulk_intervals_are_consecutive_and_whole_batch_rolls_back_on_conflict(): void
    {
        $f = $this->fixture();
        $second = $this->task($f['coord'], $f['dept'], 'Second inspection');
        $third = $this->task($f['coord'], $f['dept'], 'Conflicting inspection');
        $targets = [['source' => 'task', 'id' => $f['task']->id, 'version' => 0], ['source' => 'task', 'id' => $second->id, 'version' => 0]];
        $this->save($f, ['targets' => $targets])->assertRedirect();
        $rows = WorkAssignment::orderBy('id')->get();
        $this->assertTrue($rows[0]->ends_at->equalTo($rows[1]->starts_at));
        $fourth = $this->task($f['coord'], $f['dept'], 'Fourth inspection');
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $third->id, 'version' => 0], ['source' => 'task', 'id' => $fourth->id, 'version' => 0]], 'starts_at' => $rows[0]->starts_at->timezone(config('well_testing.timezone'))->format('Y-m-d\TH:i')])->assertUnprocessable()->assertJsonValidationErrors('member_ids');
        $this->assertSame(2, WorkAssignment::count());
        $this->assertNull($third->fresh()->assigned_to_user_id);
        $this->assertNull($fourth->fresh()->assigned_to_user_id);
    }

    public function test_stale_versions_and_wrong_team_members_are_rejected(): void
    {
        $f = $this->fixture();
        $foreign = $this->fixture('WIRELINE');
        $this->save($f, ['member_ids' => [$foreign['op']->id], 'primary_operator_id' => $foreign['op']->id])->assertUnprocessable();
        $this->assertSame(0, WorkAssignment::count());
        $this->save($f)->assertRedirect();
        $this->save($f)->assertConflict();
        $this->assertSame(1, WorkAssignment::count());
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => 1]], 'member_ids' => [$f['assistant']->id], 'primary_operator_id' => $f['assistant']->id])->assertUnprocessable();
    }

    public function test_handover_revokes_old_assignments_preserves_snapshot_and_allows_release(): void
    {
        $f = $this->fixture();
        $this->save($f)->assertRedirect();
        $old = WorkAssignment::firstOrFail();
        $member = $f['team']->activeMembers()->where('user_id', $f['op']->id)->firstOrFail();
        $this->deleteJson(route('teams.release', [$f['team'], $member]))->assertUnprocessable();
        $this->postJson(route('teams.archive', $f['team']))->assertUnprocessable();
        $new = User::factory()->create(['department_id' => $f['dept']->id]);
        $f['team']->members()->create(['user_id' => $new->id, 'job' => 'operator', 'capabilities' => ['view', 'record']]);
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => $old->id]], 'member_ids' => [$new->id], 'primary_operator_id' => $new->id])->assertRedirect();
        $this->assertNotNull($old->fresh()->ended_at);
        $this->assertSame($f['op']->name, $old->fresh()->members_snapshot[0]['name']);
        $this->assertFalse($f['task']->fresh()->isAssignedTo($f['op']->id));
        $this->deleteJson(route('teams.release', [$f['team'], $member]))->assertRedirect();
        $this->assertNotNull($member->fresh()->released_at);
        app(WorkAssignmentService::class)->standalone('task', 999999);
        $this->expectException(ValidationException::class);
        app(WorkAssignmentService::class)->standalone('task', $f['task']->id);
    }

    public function test_booking_conflicts_are_checked_in_both_directions_and_preview_is_scoped(): void
    {
        $f = $this->fixture();
        $d = $this->payload($f);
        $start = Carbon::parse($d['starts_at'], config('well_testing.timezone'))->utc();
        OperationReservation::create(['user_id' => $f['sup']->id, 'operator_id' => $f['op']->id, 'department_id' => $f['dept']->id, 'title' => 'Equipment run', 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(2), 'status' => 'confirmed', 'kind' => 'work']);
        $this->save($f)->assertUnprocessable();
        OperationReservation::query()->delete();
        $this->save($f)->assertRedirect();
        $foreign = $this->fixture('WIRELINE');
        $this->actingAs($foreign['coord'])->getJson(route('coordination.availability', $d))->assertForbidden();
        $this->expectException(ValidationException::class);
        app(OperationsBooking::class)->reserve($f['sup'], ['operator_id' => $f['op']->id, 'department_id' => $f['dept']->id, 'title' => 'Conflicting booking', 'starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHour()->toIso8601String(), 'kind' => 'work']);
    }

    public function test_team_creation_membership_and_archive_are_scoped_and_reversible(): void
    {
        $f = $this->fixture();
        $foreign = $this->fixture('WIRELINE');
        $this->actingAs($f['coord'])->postJson(route('teams.store'), ['name' => 'New crew', 'department_id' => $f['dept']->id, 'supervisor_id' => $f['sup']->id])->assertRedirect();
        $this->postJson(route('teams.store'), ['name' => 'Forbidden crew', 'department_id' => $foreign['dept']->id, 'supervisor_id' => $foreign['sup']->id])->assertForbidden();
        $this->postJson(route('teams.member', $f['team']), ['user_id' => $foreign['op']->id, 'job' => 'operator', 'capabilities' => ['view', 'record']])->assertUnprocessable();
        $this->postJson(route('teams.member', $f['team']), ['user_id' => User::factory()->create()->id, 'job' => 'operator', 'capabilities' => ['admin']])->assertUnprocessable();
        $this->postJson(route('teams.archive', $f['team']))->assertRedirect();
        $this->assertNotNull($f['team']->fresh()->archived_at);
        $this->assertSame(0, $f['team']->activeMembers()->count());
        $this->assertSame(2, $f['team']->members()->count());
        $this->postJson(route('teams.member', $f['team']), ['user_id' => User::factory()->create()->id, 'job' => 'operator', 'capabilities' => ['view']])->assertUnprocessable();
    }

    public function test_well_testing_team_assignment_uses_selected_supervisor_operator_and_assistant(): void
    {
        $f = $this->fixture('WELL_TESTING');
        $field = OilField::create(['name' => 'Field', 'code' => 'F']);
        $tower = Tower::create(['name' => 'Site', 'code' => 'S', 'oil_field_id' => $field->id]);
        $well = OilString::create(['name' => 'Well', 'code' => 'W', 'tower_id' => $tower->id]);
        $unit = TestVessel::create(['name' => 'Unit', 'code' => 'U']);
        $request = TVTestRequest::create(['oil_field_id' => $field->id, 'tower_id' => $tower->id, 'test_vessel_id' => $unit->id, 'requested_by_user_id' => $f['sup']->id, 'test_date' => now()->addDay(), 'shift' => 'morning', 'status' => 'open']);
        $test = $request->wells()->create(['oil_string_id' => $well->id, 'supervisor_id' => $f['sup']->id, 'status' => 'pending']);
        $this->save($f, ['targets' => [['source' => 'well_test', 'id' => $test->id, 'version' => 0]]])->assertRedirect();
        $test->refresh();
        $this->assertSame($f['team']->id, $test->team_id);
        $this->assertSame($f['sup']->id, $test->supervisor_id);
        $this->assertSame($f['assistant']->id, $test->assistant_id);
        $this->assertSame($f['op']->id, $test->operator_id);
        $this->actingAs($f['coord'])->get(route('well_testing.show', ['well' => $test->id, 'overview' => 1]))->assertOk();
        $this->assertFalse(app(OperationsAccess::class)->execute($f['coord'], $test));
        foreach (['sup', 'op', 'assistant'] as $key) {
            $this->assertSame(1, $f[$key]->notifications()->where('data->source', 'well_test')->count());
        }
    }

    public function test_legacy_team_assignment_keeps_primary_pivot_and_history_consistent(): void
    {
        $f = $this->fixture();
        $plan = MonthlyPlan::factory()->create();
        $task = PlanTask::withoutEvents(fn () => PlanTask::create(['monthly_plan_id' => $plan->id, 'department_id' => $f['dept']->id, 'sno' => 1, 'well_number' => '100', 'string_number' => '1', 'well_full_name' => 'Legacy coordinated well', 'state' => 'submitted_to_surveillance', 'scheduled_date' => today()]));
        $this->save($f, ['targets' => [['source' => 'legacy', 'id' => $task->id, 'version' => 0]]])->assertRedirect();
        $this->assertSame($f['op']->id, $task->fresh()->assigned_operator_id);
        $this->assertSame(2, $task->operators()->count());
        $this->assertSame('assigned_to_department', $task->fresh()->state->value);
        $this->assertSame(1, $task->stateHistories()->count());
        $this->assertSame(1, $f['op']->notifications()->where('data->source', 'legacy')->count());
        foreach (['op', 'assistant', 'sup'] as $key) {
            $this->actingAs($f[$key])->get('/my-work')->assertOk()->assertSee('Legacy coordinated well');
        }
        $this->actingAs($f['coord'])->get('/coordination?tab=people')->assertOk()->assertSee('Legacy coordinated well');
        $this->assertSame(1, WorkAssignment::openWork()->count());
        $task->update(['state' => 'completed', 'completion_status' => 'completed']);
        $this->assertSame(0, WorkAssignment::openWork()->count());
        $this->save($f)->assertRedirect();
    }

    public function test_later_bulk_failure_rolls_back_earlier_assignment_and_pivot(): void
    {
        $f = $this->fixture();
        $second = $this->task($f['coord'], $f['dept'], 'Second slot conflict');
        $data = $this->payload($f);
        $start = Carbon::parse($data['starts_at'], config('well_testing.timezone'))->utc();
        OperationReservation::create(['user_id' => $f['sup']->id, 'operator_id' => $f['op']->id, 'department_id' => $f['dept']->id, 'title' => 'Second slot booking', 'starts_at' => $start->copy()->addHours(2), 'ends_at' => $start->copy()->addHours(3), 'status' => 'confirmed']);
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => 0], ['source' => 'task', 'id' => $second->id, 'version' => 0]]])->assertUnprocessable();
        $this->assertSame(0, WorkAssignment::count());
        $this->assertSame(0, $f['task']->operators()->count());
        $this->assertSame('submitted_to_surveillance', $f['task']->fresh()->state->value);
        $this->assertSame(0, $f['task']->stateHistories()->count());
    }

    public function test_compatibility_assignment_cannot_overwrite_team_and_nonmembers_cannot_be_primary(): void
    {
        $f = $this->fixture();
        $this->save($f, ['primary_operator_id' => User::factory()->create()->id])->assertUnprocessable();
        $this->save($f)->assertRedirect();
        $before = $f['task']->fresh()->assigned_to_user_id;
        $this->postJson(route('tasks.assign', $f['task']), ['operator_ids' => [$f['op']->id], 'primary_operator_id' => $f['op']->id])->assertUnprocessable();
        $this->assertSame($before, $f['task']->fresh()->assigned_to_user_id);
        $this->assertSame(2, $f['task']->operators()->count());
        $f['task']->update(['state' => 'completed']);
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => WorkAssignment::first()->id]]])->assertUnprocessable();
    }

    public function test_administrator_appointments_do_not_grant_coordinators_approval_roles(): void
    {
        $f = $this->fixture();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $person = User::factory()->create();
        $this->actingAs($admin)->postJson(route('teams.appointment'), ['user_id' => $person->id, 'department_id' => $f['dept']->id, 'job' => 'coordinator'])->assertRedirect();
        $this->assertTrue(app(CoordinationAccess::class)->coordinates($person, $f['dept']->id));
        $this->assertFalse($person->supervises('MPFM'));
        $this->actingAs($person)->postJson(route('teams.appointment'), ['user_id' => $person->id, 'department_id' => $f['dept']->id, 'job' => 'supervisor'])->assertForbidden();
        $this->get('/coordination?tab=teams')->assertOk()->assertDontSee('Department appointments · Administrator');
    }

    public function test_bulk_handover_can_reorder_existing_intervals_without_false_conflicts(): void
    {
        $f = $this->fixture();
        $second = $this->task($f['coord'], $f['dept'], 'Second task');
        $targets = [['source' => 'task', 'id' => $f['task']->id, 'version' => 0], ['source' => 'task', 'id' => $second->id, 'version' => 0]];
        $data = $this->payload($f, ['targets' => $targets]);
        $this->actingAs($f['coord'])->postJson(route('coordination.assign'), $data)->assertRedirect();
        $rows = WorkAssignment::orderBy('id')->get();
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $second->id, 'version' => $rows[1]->id], ['source' => 'task', 'id' => $f['task']->id, 'version' => $rows[0]->id]], 'starts_at' => $data['starts_at']])->assertRedirect();
        $this->assertSame(4, WorkAssignment::count());
        $this->assertSame(2, WorkAssignment::whereNull('ended_at')->count());
        $f['team']->update(['name' => 'Renamed team']);
        $f['sup']->update(['name' => 'Renamed supervisor']);
        $this->assertSame('North crew', $rows[0]->fresh()->context_snapshot['team_name']);
    }

    public function test_team_capabilities_allow_execution_without_global_roles_but_never_approval(): void
    {
        $f = $this->fixture('WIRELINE');
        $this->save($f)->assertRedirect();
        $f['task']->refresh();
        $machine = app(TaskStateMachine::class);
        $this->assertTrue($machine->canUserTransition($f['task'], TaskState::IN_PROGRESS, $f['op']));
        $this->assertFalse($machine->canUserTransition($f['task'], TaskState::JOB_OFFICER_APPROVED, $f['op']));
        $this->assertFalse($machine->canUserTransition($f['task'], TaskState::DEPARTMENT_REVIEWED, $f['coord']));
        $this->actingAs($f['op'])->get(route('tasks.show', $f['task']))->assertOk()->assertSee('Start Task');
        $machine->transition($f['task'], TaskState::IN_PROGRESS, $f['op']);
        $this->assertSame('in_progress', $f['task']->fresh()->state->value);
    }

    public function test_assignment_alerts_are_private_deduplicated_and_transactional(): void
    {
        $f = $this->fixture();
        $payload = $this->payload($f);
        $this->actingAs($f['coord'])->postJson(route('coordination.assign'), $payload)->assertRedirect();
        foreach (['sup', 'op', 'assistant'] as $key) {
            $this->assertSame(1, $f[$key]->unreadNotifications()->count());
            $note = $f[$key]->unreadNotifications()->first();
            $this->assertSame('work_assignment_changed', $note->data['event']);
            $this->assertSame('assigned', $note->data['change']);
            $this->assertSame(route('my_work.index'), $note->data['url']);
            $this->assertSame(1, app(WorkspaceFeed::class)->workVersion($f[$key]));
        }
        $this->assertSame(0, $f['coord']->notifications()->count());
        $this->postJson(route('coordination.assign'), $payload)->assertRedirect();
        $this->assertSame(3, DB::table('notifications')->count());
        $this->assertSame(1, app(WorkspaceFeed::class)->workVersion($f['op']));
    }

    public function test_reassignment_alerts_old_and_new_crew_and_refresh_removes_old_personal_work(): void
    {
        $f = $this->fixture();
        $next = $this->fixture();
        $this->save($f)->assertRedirect();
        $old = WorkAssignment::firstOrFail();
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => $old->id]], 'team_id' => $next['team']->id, 'member_ids' => [$next['op']->id, $next['assistant']->id], 'primary_operator_id' => $next['op']->id])->assertRedirect();
        foreach (['sup', 'op', 'assistant'] as $key) {
            $removed = $f[$key]->notifications()->where('data->change', 'removed')->firstOrFail();
            $this->assertStringNotContainsString($next['team']->name, $removed->data['message']);
            $this->assertSame(2, app(WorkspaceFeed::class)->workVersion($f[$key]));
            $added = $next[$key]->notifications()->firstOrFail();
            $this->assertSame('assigned', $added->data['change']);
            $this->actingAs($f[$key])->getJson('/my-work', ['X-My-Work-Refresh' => '1'])->assertOk()->assertJsonPath('work_version', 2)->assertDontSee('First inspection');
            $this->actingAs($next[$key])->getJson('/my-work?q=First', ['X-My-Work-Refresh' => '1'])->assertOk()->assertSee('First inspection');
        }
    }

    public function test_retained_crew_receives_one_update_and_a_failed_bulk_has_no_phantom_alerts(): void
    {
        $f = $this->fixture();
        $this->save($f)->assertRedirect();
        $old = WorkAssignment::firstOrFail();
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => $old->id]], 'reason' => 'Updated schedule and instructions'])->assertRedirect();
        foreach (['sup', 'op', 'assistant'] as $key) {
            $this->assertSame(2, $f[$key]->notifications()->count());
            $this->assertSame(1, $f[$key]->notifications()->where('data->change', 'updated')->count());
        }
        $third = $this->task($f['coord'], $f['dept'], 'Third job');
        $fourth = $this->task($f['coord'], $f['dept'], 'Fourth job');
        $start = now(config('well_testing.timezone'))->addDays(2)->startOfHour();
        OperationReservation::create(['user_id' => $f['sup']->id, 'operator_id' => $f['op']->id, 'department_id' => $f['dept']->id, 'title' => 'Late collision', 'starts_at' => $start->copy()->utc()->addHours(2), 'ends_at' => $start->copy()->utc()->addHours(3), 'status' => 'confirmed']);
        $this->save($f, ['targets' => [['source' => 'task', 'id' => $third->id, 'version' => 0], ['source' => 'task', 'id' => $fourth->id, 'version' => 0]], 'starts_at' => $start->format('Y-m-d\TH:i')])->assertUnprocessable();
        $this->assertSame(6, DB::table('notifications')->count());
        $this->assertSame(2, app(WorkspaceFeed::class)->workVersion($f['op']));
        $this->assertNull($third->fresh()->assigned_to_user_id);
    }

    public function test_workspace_feed_is_user_scoped_bounded_and_omits_unchanged_dropdown(): void
    {
        $f = $this->fixture();
        $other = User::factory()->create();
        $this->save($f)->assertRedirect();
        $first = $this->actingAs($f['op'])->getJson(route('workspace.updates'))->assertOk()->assertJsonPath('unread_count', 1)->assertJsonPath('work_version', 1)->assertSee('First inspection');
        $this->assertStringContainsString('no-store', $first->headers->get('Cache-Control'));
        $this->getJson(route('workspace.updates', ['notifications_version' => $first->json('notifications_version')]))->assertOk()->assertJsonMissingPath('notifications_html');
        $this->actingAs($other)->getJson(route('workspace.updates', ['user_id' => $f['op']->id]))->assertOk()->assertJsonPath('unread_count', 0)->assertJsonPath('work_version', 0)->assertDontSee('First inspection');
        $this->actingAs($f['op']);
        for ($i = 0; $i < 15; $i++) {
            $f['op']->notifyNow(new WorkAssignmentChanged(['type' => 'info', 'title' => 'Additional note '.$i, 'message' => 'Scoped note', 'url' => route('my_work.index')]));
        }
        $feed = $this->getJson(route('workspace.updates'))->assertOk()->assertJsonPath('unread_count', 16);
        $this->assertSame(10, substr_count($feed->json('notifications_html'), 'class="notification-item"'));
    }

    public function test_work_refresh_preserves_filters_and_checks_supervised_scope_on_every_request(): void
    {
        $f = $this->fixture();
        $this->save($f)->assertRedirect();
        $this->actingAs($f['op']);
        $response = $this->getJson('/my-work?scope=mine&status=active&q=First&view=tasks', ['X-My-Work-Refresh' => '1'])->assertOk()->assertJsonPath('work_version', 1)->assertSee('First inspection');
        $this->assertStringContainsString('value="First"', $response->json('html'));
        $this->assertStringNotContainsString('X-My-Work-Refresh', $response->json('html'));
        $this->assertSame(64, strlen($response->json('fingerprint')));
        $this->getJson('/my-work?scope=team', ['X-My-Work-Refresh' => '1'])->assertForbidden();
        $this->actingAs($f['sup'])->getJson('/my-work?scope=team', ['X-My-Work-Refresh' => '1'])->assertOk();
        DepartmentAppointment::where('user_id', $f['sup']->id)->delete();
        $this->getJson('/my-work?scope=team', ['X-My-Work-Refresh' => '1'])->assertForbidden();
        auth()->logout();
        $this->getJson(route('workspace.updates'))->assertUnauthorized();
    }

    public function test_live_schedule_and_today_counts_use_the_assignment_time_in_dubai(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));
        try {
            $f = $this->fixture();
            $this->save($f, ['starts_at' => '2026-12-04T00:30'])->assertRedirect();
            $this->actingAs($f['op'])->get('/my-work?status=today')->assertOk()->assertViewHas('counts', fn ($c) => $c['today'] === 0)->assertViewHas('items', fn ($p) => $p->total() === 0);
            Carbon::setTestNow(Carbon::parse('2026-12-04 00:35:00', 'Asia/Dubai'));
            $this->get('/my-work?status=today')->assertOk()->assertViewHas('counts', fn ($c) => $c['today'] === 1)->assertSee('04 Dec 2026 00:30')->assertSee('North crew');
            $version = WorkAssignment::firstOrFail()->id;
            $this->save($f, ['targets' => [['source' => 'task', 'id' => $f['task']->id, 'version' => $version]], 'starts_at' => '2026-12-05T08:00'])->assertRedirect();
            $this->actingAs($f['op'])->getJson('/my-work?status=all', ['X-My-Work-Refresh' => '1'])->assertOk()->assertJsonPath('work_version', 2)->assertSee('05 Dec 2026 08:00');
        } finally {
            Carbon::setTestNow();
        }
    }
}
