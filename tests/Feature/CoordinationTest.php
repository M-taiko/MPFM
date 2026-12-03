<?php

namespace Tests\Feature;

use App\Domains\Task\Models\Task;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\OperationReservation;
use App\Models\OperationTeam;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use App\Models\WorkAssignment;
use App\Services\OperationsAccess;
use App\Services\OperationsBooking;
use App\Services\WorkAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        $this->actingAs($f['coord'])->get(route('well_testing.show',$test))->assertOk();
        $this->assertFalse(app(OperationsAccess::class)->execute($f['coord'],$test));
    }
}
