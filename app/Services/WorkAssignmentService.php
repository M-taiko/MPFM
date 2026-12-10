<?php

namespace App\Services;

use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Task\Models\Task;
use App\Domains\Task\Services\TaskStateMachine;
use App\Enums\TaskState;
use App\Models\Department;
use App\Models\OperationReservation;
use App\Models\OperationTeam;
use App\Models\PlanTask;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Models\WorkAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkAssignmentService
{
    public function record(string $source, int $id, bool $lock = false): Model
    {
        $class = match ($source) {
            'task' => Task::class,'legacy' => PlanTask::class,'well_test' => TVTestRequestWell::class,default => abort(404)
        };
        $q = $class::query();
        if ($lock) {
            $q->lockForUpdate();
        }
        $record = $q->findOrFail($id);
        abort_if($record->getRawOriginal('deleted_at') !== null, 404);
        if ($source === 'well_test') {
            abort_if(! $record->request, 404);
        }

        return $record;
    }

    public function department(Model $record): int
    {
        return $record instanceof TVTestRequestWell ? (int) Department::where('code', 'WELL_TESTING')->value('id') : (int) ($record->department_id ?: Department::where('code', 'MPFM')->value('id'));
    }

    public function open(string $source, int $id): bool
    {
        try {
            $r = $this->record($source, $id);
            if ($r instanceof TVTestRequestWell) {
                return in_array($r->status, ['pending', 'in_progress', 'rejected', 'submitted']) && in_array($r->request->status, ['open', 'in_progress']);
            }

            return $r->state?->value !== 'completed' && (! ($r instanceof PlanTask) || $r->completion_status !== 'completed');
        } catch (ModelNotFoundException|HttpException $e) {
            return false;
        }
    }

    public function version(string $source, int $id): int
    {
        return Schema::hasTable('work_assignments') ? (int) WorkAssignment::where('source', $source)->where('source_id', $id)->max('id') : 0;
    }

    public function standalone(string $source, int $id): void
    {
        if (Schema::hasTable('work_assignments') && WorkAssignment::where('source', $source)->where('source_id', $id)->whereNotNull('team_id')->whereNull('ended_at')->exists()) {
            throw ValidationException::withMessages(['assignment' => 'This task is managed by a team. Reassign it from the Coordination workspace.']);
        }
    }

    public function authorize(User $actor, Model $record, ?OperationTeam $team = null): void
    {
        $access = app(CoordinationAccess::class);
        $dept = $this->department($record);
        $legacyOffice = $actor->hasAnyRole(['surveillance_supervisor', 'job_officer']) && ! $team;
        abort_unless($access->department($actor, $dept) || $legacyOffice, 403);
        if ($team) {
            abort_unless((int) $team->department_id === $dept && $access->team($actor, $team), 403);
            abort_if($team->archived_at, 422, 'The selected team is archived.');
            abort_unless($team->supervisor->supervises($team->department->code), 422, 'The team supervisor is no longer appointed to this department.');
        }
        if ($record instanceof TVTestRequestWell && ! $actor->isStrictAdmin() && ! $access->coordinates($actor, $dept)) {
            abort_unless((int) $record->supervisor_id === $actor->id, 403);
        }
    }

    private function mutable(Model $record): void
    {
        if ($record instanceof TVTestRequestWell) {
            if (! in_array($record->status, ['pending', 'in_progress', 'rejected']) || ! in_array($record->request->status, ['open', 'in_progress'])) {
                throw ValidationException::withMessages(['assignment' => 'This well test is closed or under review.']);
            }
        } elseif (! in_array($record->state?->value, ['submitted_to_surveillance', 'assigned_to_department', 'assigned_to_mpfm', 'in_progress'])) {
            throw ValidationException::withMessages(['assignment' => 'Submit this task before assigning it. Reviewed and completed tasks cannot be reassigned.']);
        }
    }

    public function assign(User $actor, string $source, int $id, array $data): WorkAssignment
    {
        return DB::transaction(function () use ($actor, $source, $id, $data) {
            $record = $this->record($source, $id, true);
            $team = OperationTeam::with('department')->lockForUpdate()->findOrFail($data['team_id']);
            $this->authorize($actor, $record, $team);
            if ($source === 'well_test' && $record->request->equipment_package_id &&
                ((int) $record->request->equipment_package_id !== (int) $team->equipment_package_id || (int) $record->supervisor_id !== (int) $team->supervisor_id)) {
                throw ValidationException::withMessages(['team_id' => 'Choose the assigned testing package and its responsible supervisor.']);
            }
            $primary = (int) $data['primary_operator_id'];
            $ids = array_values(array_unique(array_map('intval', $data['member_ids'])));
            sort($ids);
            $start = Carbon::parse($data['starts_at'])->utc();
            $end = Carbon::parse($data['ends_at'])->utc();
            abort_unless($end->gt($start) && $start->diffInDays($end) <= 31, 422, 'Choose an interval of at most 31 days.');
            $payload = ['source' => $source, 'id' => $id, 'team' => $team->id, 'primary' => $primary, 'members' => $ids, 'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(), 'reason' => $data['reason']];
            $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $duplicate = WorkAssignment::where('request_key', $data['request_key'])->first();
            if ($duplicate) {
                abort_unless((int) $duplicate->assigned_by === $actor->id && hash_equals($duplicate->fingerprint, $fingerprint), 409, 'This request key was already used for another assignment.');

                return $duplicate;
            }
            abort_unless((int) $data['expected_version'] === $this->version($source, $id), 409, 'Assignment changed. Reload before saving.');
            $this->mutable($record);
            abort_unless($start->gte(now()->subMinutes(5)), 422, 'Choose a current or future start time.');
            if (! in_array($primary, $ids, true)) {
                throw ValidationException::withMessages(['primary_operator_id' => 'The primary operator must be included in the selected members.']);
            }
            abort_unless(count($ids) > 0 && count($ids) <= 20, 422, 'Select between one and twenty members.');
            User::whereIn('id', array_unique(array_merge($ids, [$team->supervisor_id])))->orderBy('id')->lockForUpdate()->get();
            if (config('packages.enabled') && $team->equipment_package_id) {
                foreach (array_unique(array_merge($ids, [$team->supervisor_id])) as $participant) {
                    $covered = PackageAssignment::where('equipment_package_id', $team->equipment_package_id)->where('user_id', $participant)->where('starts_at', '<=', $start)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $end))->exists();
                    if (! $covered) {
                        throw ValidationException::withMessages(['member_ids' => 'Every participant and supervisor must be assigned to this package for the entire task interval.']);
                    }
                }
            }
            $members = $team->activeMembers()->whereIn('user_id', $ids)->with('user')->lockForUpdate()->get();
            if ($members->count() !== count($ids)) {
                throw ValidationException::withMessages(['member_ids' => 'Select active members of this team only.']);
            }
            $lead = $members->firstWhere('user_id', $primary);
            if (! $lead || $lead->job !== 'operator') {
                throw ValidationException::withMessages(['primary_operator_id' => 'Select an operator as the primary person.']);
            }
            foreach ($members as $member) {
                if (! in_array('record', $member->capabilities)) {
                    throw ValidationException::withMessages(['member_ids' => 'Every selected person needs the Record capability.']);
                }
            }
            if ($source === 'well_test' && ($members->where('job', 'operator')->count() !== 1 || $members->where('job', 'assistant_operator')->count() > 1)) {
                throw ValidationException::withMessages(['member_ids' => 'Well Testing supports one operator and one optional assistant.']);
            }
            foreach ($ids as $userId) {
                $this->available($userId, $source, $id, $start, $end, $data['batch_targets'] ?? []);
            }
            $previousPeople = app(AssignmentAlerts::class)->previousPeople($record, $source);
            $snapshot = $members->map(fn ($m) => ['user_id' => $m->user_id, 'name' => $m->user->name, 'job' => $m->job, 'primary' => $m->user_id === $primary])->values()->all();
            WorkAssignment::where('source', $source)->where('source_id', $id)->whereNull('ended_at')->update(['ended_at' => now()]);
            $assignment = WorkAssignment::create(['source' => $source, 'source_id' => $id, 'department_id' => $team->department_id, 'team_id' => $team->id, 'supervisor_id' => $team->supervisor_id, 'primary_operator_id' => $primary, 'assigned_by' => $actor->id, 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'title' => $record->title ?? $record->well_full_name ?? $record->oilString?->name ?? 'Well test #'.$id, 'context_snapshot' => ['team_name' => $team->name, 'supervisor_name' => $team->supervisor->name, 'department_name' => $team->department->name], 'members_snapshot' => $snapshot, 'reason' => $data['reason'], 'starts_at' => $start, 'ends_at' => $end]);
            foreach ($members as $m) {
                $assignment->members()->create(['user_id' => $m->user_id, 'job' => $m->job]);
            }
            if ($record instanceof TVTestRequestWell) {
                $record->update(['team_id' => $team->id, 'supervisor_id' => $team->supervisor_id, 'operator_id' => $primary, 'assistant_id' => $members->firstWhere('job', 'assistant_operator')?->user_id]);
            } else {
                $this->syncPeople($record, $ids, $primary);
                if ($record->state?->value === 'submitted_to_surveillance') {
                    $old = $record->state->value;
                    $record->update(['state' => 'assigned_to_department']);
                    $history = $record->stateHistories()->make(['from_state' => $old, 'to_state' => 'assigned_to_department', 'changed_by' => $actor->id, 'changed_by_role' => 'coordinator', 'notes' => $data['reason']]);
                    $history->forceFill(['created_at' => now()])->save();
                }
            }
            app(OperationsAccess::class)->audit($actor, 'work.assigned', 'work_assignment', $assignment->id, ['department_id' => $team->department_id, 'source' => $source, 'source_id' => $id, 'team_id' => $team->id, 'members' => $snapshot]);

            app(AssignmentAlerts::class)->deliver($assignment, $actor, $previousPeople);

            return $assignment;
        }, 3);
    }

    private function syncPeople(Model $record, array $ids, ?int $primary): void
    {
        $pivot = [];
        foreach ($ids as $id) {
            $pivot[$id] = ['assigned_at' => now(), 'is_primary' => $id === $primary];
        }
        $record->operators()->sync($pivot);
        $record->update([$record instanceof Task ? 'assigned_to_user_id' : 'assigned_operator_id' => $primary]);
    }

    public function available(int $userId, string $source, int $sourceId, Carbon $start, Carbon $end, array $ignore = []): void
    {
        // Work already in progress without a schedule remains occupied until a coordinator schedules or hands it over.
        foreach (['task' => Task::class, 'legacy' => PlanTask::class] as $kind => $class) {
            $key = $kind === 'task' ? 'assigned_to_user_id' : 'assigned_operator_id';
            $q = $class::where('state', 'in_progress')->where(fn ($q) => $q->where($key, $userId)->orWhereHas('operators', fn ($p) => $p->where('users.id', $userId)));
            if ($kind === 'task') {
                $q->whereNull('deleted_at');
            }
            if ($source === $kind) {
                $q->where('id', '!=', $sourceId);
            }
            foreach ($ignore as $target) {
                if ($target['source'] === $kind) {
                    $q->where('id', '!=', $target['id']);
                }
            }
            $q->whereNotExists(fn ($a) => $a->selectRaw('1')->from('work_assignments as live')->whereColumn('live.source_id', $kind === 'task' ? 'tasks.id' : 'plan_tasks.id')->where('live.source', $kind)->whereNull('live.ended_at'));
            if ($q->exists()) {
                throw ValidationException::withMessages(['member_ids' => 'A selected person has unscheduled work in progress. Schedule or hand over that work first.']);
            }
        }
        $wellBusy = TVTestRequestWell::where(fn ($q) => $q->where('operator_id', $userId)->orWhere('assistant_id', $userId))->whereIn('status', ['pending', 'in_progress', 'rejected'])->whereHas('request', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))->where(fn ($q) => $q->where('status', 'in_progress')->orWhereHas('request', fn ($r) => $r->whereBetween('test_date', [$start->copy()->timezone(config('well_testing.timezone'))->toDateString(), $end->copy()->subSecond()->timezone(config('well_testing.timezone'))->toDateString()])))->whereNotExists(fn ($a) => $a->selectRaw('1')->from('work_assignments as live')->whereColumn('live.source_id', 'tv_test_request_wells.id')->where('live.source', 'well_test')->whereNull('live.ended_at'));
        if ($source === 'well_test') {
            $wellBusy->where('id', '!=', $sourceId);
        }
        foreach ($ignore as $target) {
            if ($target['source'] === 'well_test') {
                $wellBusy->where('id', '!=', $target['id']);
            }
        }
        if ($wellBusy->exists()) {
            throw ValidationException::withMessages(['member_ids' => 'A selected person has another unscheduled well test. Schedule or hand over that test first.']);
        }
        $busy = WorkAssignment::whereNull('ended_at')->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            ->where(fn ($q) => $q->where('source', '!=', $source)->orWhere('source_id', '!=', $sourceId))
            ->whereHas('members', fn ($q) => $q->where('user_id', $userId))->when($ignore, function ($q) use ($ignore) {
                foreach ($ignore as $target) {
                    $q->where(fn ($q) => $q->where('source', '!=', $target['source'])->orWhere('source_id', '!=', $target['id']));
                }
            })->lockForUpdate()->get();
        foreach ($busy as $assignment) {
            if ($this->open($assignment->source, $assignment->source_id)) {
                throw ValidationException::withMessages(['member_ids' => 'A selected member is already assigned during this interval.']);
            }
        }
        if (OperationReservation::where('operator_id', $userId)->where('status', 'confirmed')->where('starts_at', '<', $end)->where('ends_at', '>', $start)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['member_ids' => 'A selected member has an overlapping resource reservation.']);
        }
    }

    public function people(User $actor, string $source, int $id, array $ids, ?int $primary, ?string $reason = null): void
    {
        DB::transaction(function () use ($actor, $source, $id, $ids, $primary, $reason) {
            $record = $this->record($source, $id, true);
            $this->authorize($actor, $record);
            $this->standalone($source, $id);
            $this->mutable($record);
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if ($ids && ! in_array($primary, $ids, true)) {
                throw ValidationException::withMessages(['primary_operator_id' => 'Choose a primary operator from the assigned people.']);
            }
            if (! $ids) {
                $primary = null;
            }
            User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $people = User::whereIn('id', $ids)->get();
            abort_unless($people->count() === count($ids), 422, 'A selected user no longer exists.');
            foreach ($people as $person) {
                $department = $this->department($record);
                $qualified = (int) $person->department_id === $department || $person->appointments()->where('department_id', $department)->whereIn('job', ['operator', 'assistant_operator'])->exists() || $person->teamMemberships()->whereNull('released_at')->whereHas('team', fn ($q) => $q->where('department_id', $department))->exists();
                if (! $qualified || $person->isStrictAdmin() || $person->isFullAccess()) {
                    throw ValidationException::withMessages(['operator_ids' => 'Select eligible operators in the task department.']);
                }
            }
            $this->syncPeople($record, $ids, $primary);
            if ($ids && $record->state?->value === 'submitted_to_surveillance') {
                // Preserve the existing state machine and its approval rules for legacy individual assignment.
                if ($record instanceof Task) {
                    app(TaskStateMachine::class)->transition($record, TaskState::ASSIGNED_TO_DEPARTMENT, $actor, $reason);
                }
            }
            app(OperationsAccess::class)->audit($actor, 'work.people_updated', $source, $id, ['department_id' => $this->department($record), 'members' => $ids, 'primary' => $primary, 'reason' => $reason]);
        }, 3);
    }

    public function assertMemberIdle(int $userId, int $departmentId): void
    {
        if (Schema::hasTable('work_assignments')) {
            $assignments = WorkAssignment::whereNull('ended_at')->where('department_id', $departmentId)->whereHas('members', fn ($q) => $q->where('user_id', $userId))->get();
            foreach ($assignments as $a) {
                if ($this->open($a->source, $a->source_id)) {
                    throw ValidationException::withMessages(['release' => 'Reassign active work before releasing this member.']);
                }
            }
        }
        $task = Task::where('department_id', $departmentId)->whereNull('deleted_at')->where('state', '!=', 'completed')->where(fn ($q) => $q->where('assigned_to_user_id', $userId)->orWhereHas('operators', fn ($m) => $m->where('users.id', $userId)))->exists();
        $legacy = PlanTask::where('department_id', $departmentId)->where('state', '!=', 'completed')->where(fn ($q) => $q->whereNull('completion_status')->orWhere('completion_status', '!=', 'completed'))->where(fn ($q) => $q->where('assigned_operator_id', $userId)->orWhereHas('operators', fn ($m) => $m->where('users.id', $userId)))->exists();
        if (TVTestRequestWell::where(fn ($q) => $q->where('operator_id', $userId)->orWhere('assistant_id', $userId))->whereIn('status', ['pending', 'in_progress', 'rejected', 'submitted'])->whereHas('request', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))->exists()) {
            throw ValidationException::withMessages(['release' => 'Reassign active well tests before releasing this member.']);
        }
        if ($task || $legacy) {
            throw ValidationException::withMessages(['release' => 'Reassign active tasks before releasing this member.']);
        }
    }
}
