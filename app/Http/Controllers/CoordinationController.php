<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\OperationTeam;
use App\Models\User;
use App\Models\WorkAssignment;
use App\Services\CoordinationAccess;
use App\Services\MyWork;
use App\Services\WorkAssignmentService;
use App\Support\MultiFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class CoordinationController extends Controller
{
    public function availability(Request $r, WorkAssignmentService $service, CoordinationAccess $access)
    {
        $d = $r->validate(['team_id' => 'required|integer|exists:operation_teams,id', 'starts_at' => 'required|date', 'duration_minutes' => 'required|integer|min:15|max:1440', 'targets' => 'required|array|min:1|max:20', 'targets.*.source' => 'required|in:task,legacy,well_test', 'targets.*.id' => 'required|integer|min:1']);
        $team = OperationTeam::findOrFail($d['team_id']);
        abort_unless($access->team($r->user(), $team), 403);
        abort_if($team->archived_at, 422);
        $start = Carbon::parse($d['starts_at'], config('well_testing.timezone', 'Asia/Dubai'))->utc();
        $records = [];
        foreach ($d['targets'] as $t) {
            $record = $service->record($t['source'], $t['id']);
            $service->authorize($r->user(), $record, $team);
            $records[] = $t;
        }
        $people = $team->activeMembers()->get()->map(function ($member) use ($records, $start, $d, $service) {
            $available = true;
            foreach ($records as $i => $t) {
                $slot = $start->copy()->addMinutes($i * $d['duration_minutes']);
                try {
                    $service->available($member->user_id, $t['source'], $t['id'], $slot, $slot->copy()->addMinutes((int) $d['duration_minutes']), $records);
                } catch (ValidationException $e) {
                    $available = false;
                }
            }

            return ['id' => $member->user_id, 'available' => $available];
        });

        return response()->json(['people' => $people]);
    }

    public function index(Request $r, CoordinationAccess $access, MyWork $work)
    {
        abort_unless($access->enter($r->user()), 403);
        $filters = $r->validate(['tab' => 'nullable|in:tasks,teams,people,history', 'department' => ['nullable', MultiFilters::rule(null, 60)], 'status' => ['nullable', MultiFilters::rule(['active', 'unassigned', 'today', 'overdue', 'closed', 'all'])], 'q' => 'nullable|string|max:100']);
        $tab = $filters['tab'] ?? 'tasks';
        $status = $filters['status'] ?? 'active';
        $actor = $r->user();
        $ids = $access->departmentIds($actor);
        $departments = Department::active()->whereIn('id', $ids)->orderBy('name')->get();
        $selectedIds = $r->filled('department') ? $departments->whereIn('code', MultiFilters::values($r->department))->pluck('id')->all() : $ids;
        $base = $work->filtered($actor, $filters + ['scope' => 'coordination'])->whereIn('kind', ['task', 'legacy', 'well_test']);
        $stats = (clone $base)->selectRaw('COALESCE(SUM(CASE WHEN finished=0 THEN 1 ELSE 0 END),0) as open_count,COALESCE(SUM(CASE WHEN finished=0 AND due_at < ? THEN 1 ELSE 0 END),0) as overdue_count', [now(config('well_testing.timezone'))->toDateString()])->first();
        $teamQuery = OperationTeam::whereIn('department_id', $selectedIds)->whereNull('archived_at');
        if (! $actor->isStrictAdmin()) {
            $teamQuery->where(fn ($q) => $q->where('supervisor_id', $actor->id)->orWhereIn('department_id', $departments->filter(fn ($d) => $access->coordinates($actor, $d->id))->pluck('id')));
        }
        $counts = ['open' => (int) $stats->open_count, 'overdue' => (int) $stats->overdue_count, 'teams' => (clone $teamQuery)->count()];
        $tasks = $teams = $people = $history = $schedule = $appointmentUsers = collect();
        if ($tab === 'tasks') {
            $base->leftJoin('work_assignments as wa', function ($j) {
                $j->on('wa.source', 'work.kind')->on('wa.source_id', 'work.record_id')->whereNull('wa.ended_at');
            })->leftJoin('operation_teams as at', 'wa.team_id', '=', 'at.id');
            $states = MultiFilters::values($status) ?: ['active'];
            if (! in_array('all', $states, true)) {
                $base->where(function ($group) use ($states, $work) {
                    foreach ($states as $state) {
                        $group->orWhere(function ($part) use ($state, $work) {
                            if ($state === 'unassigned') {
                                $part->where('finished', 0)->whereNull('wa.id');
                            } else {
                                $work->status($part, $state);
                            }
                        });
                    }
                });
            }
            $tasks = $base->select('work.*', 'wa.team_id', 'at.name as team_name')->orderBy('finished')->orderBy('due_at')->orderBy('kind')->orderBy('record_id')->paginate(20, ['*'], 'tasks_page')->withQueryString();
        }
        if ($tab === 'teams') {
            $teams = (clone $teamQuery)->with(['department', 'supervisor'])->withCount('activeMembers')->when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->q.'%'))->orderBy('name')->paginate(12, ['*'], 'teams_page')->withQueryString();
            if ($actor->isStrictAdmin()) {
                $appointmentUsers = User::when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->q.'%'))->with('appointments.department')->orderBy('name')->paginate(12, ['*'], 'users_page')->withQueryString();
            }
        }
        if ($tab === 'people') {
            $people = User::whereHas('teamMemberships', fn ($q) => $q->whereNull('released_at')->whereIn('operation_team_id', (clone $teamQuery)->select('operation_teams.id')))
                ->with(['teamMemberships' => fn ($q) => $q->whereNull('released_at')->whereIn('operation_team_id', (clone $teamQuery)->select('operation_teams.id'))->with('team.department')])
                ->when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->q.'%'))->orderBy('name')->paginate(20, ['*'], 'people_page')->withQueryString();
            $schedule = WorkAssignment::openWork()->whereIn('department_id', $selectedIds)->whereNull('ended_at')->where('ends_at', '>', now())->whereHas('members', fn ($q) => $q->whereIn('user_id', $people->pluck('id')))->with('members')->orderBy('starts_at')->limit(100)->get();
        }
        if ($tab === 'history') {
            $history = WorkAssignment::with(['team', 'actor', 'department'])->whereIn('department_id', $selectedIds)->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$r->q.'%')->orWhere('reason', 'like', '%'.$r->q.'%')))->latest('id')->paginate(20, ['*'], 'history_page')->withQueryString();
        }
        $supervisors = User::whereHas('appointments', fn ($q) => $q->whereIn('department_id', $ids)->where('job', 'supervisor'))->with(['appointments' => fn ($q) => $q->whereIn('department_id', $ids)->where('job', 'supervisor')])->orderBy('name')->get();

        return view('coordination.index', compact('tab', 'status', 'tasks', 'teams', 'people', 'history', 'departments', 'counts', 'supervisors', 'appointmentUsers', 'schedule'));
    }

    public function assignment(Request $r, WorkAssignmentService $service, CoordinationAccess $access, ?string $source = null, ?int $id = null)
    {
        abort_unless($access->enter($r->user()), 403);
        $items = $source ? [$source.':'.$id] : $r->validate(['items' => 'required|array|min:1|max:20', 'items.*' => ['required', 'distinct', 'regex:/^(task|legacy|well_test):[0-9]+$/']])['items'];
        $targets = collect($items)->map(function ($key) use ($service, $r) {
            [$source,$id] = explode(':', $key);
            $record = $service->record($source, (int) $id);
            $service->authorize($r->user(), $record);

            return ['source' => $source, 'id' => (int) $id, 'version' => $service->version($source, (int) $id), 'department_id' => $service->department($record), 'title' => $record->title ?? $record->well_full_name ?? $record->oilString?->name ?? 'Well test #'.$id];
        });
        abort_unless($targets->pluck('department_id')->unique()->count() === 1, 422, 'Select work in one department for bulk assignment.');
        $department = Department::findOrFail($targets->first()['department_id']);
        $teams = OperationTeam::with(['supervisor', 'activeMembers.user'])->where('department_id', $department->id)->whereNull('archived_at')->when(! $access->coordinates($r->user(), $department->id), fn ($q) => $q->where('supervisor_id', $r->user()->id))->orderBy('name')->get();
        $history = WorkAssignment::with(['team', 'actor'])->where('source', $targets->first()['source'])->where('source_id', $targets->first()['id'])->latest()->limit(10)->get();

        return view('coordination.assignment', compact('targets', 'teams', 'department', 'history'));
    }

    public function assign(Request $r, WorkAssignmentService $service)
    {
        $d = $r->validate(['targets' => 'required|array|min:1|max:20', 'targets.*.source' => 'required|in:task,legacy,well_test', 'targets.*.id' => 'required|integer|min:1', 'targets.*.version' => 'required|integer|min:0', 'team_id' => 'required|integer|exists:operation_teams,id', 'member_ids' => 'required|array|min:1|max:20', 'member_ids.*' => 'required|integer|distinct|exists:users,id', 'primary_operator_id' => 'required|integer|exists:users,id', 'starts_at' => 'required|date', 'duration_minutes' => 'required|integer|min:15|max:1440', 'reason' => 'required|string|max:1000', 'request_key' => 'required|uuid']);
        $keys = collect($d['targets'])->map(fn ($t) => $t['source'].':'.$t['id']);
        abort_unless($keys->unique()->count() === $keys->count(), 422, 'Select each task only once.');
        $start = Carbon::parse($d['starts_at'], config('well_testing.timezone', 'Asia/Dubai'))->utc();
        DB::transaction(function () use ($d, $start, $r, $service) {
            foreach (collect($d['targets'])->sortBy(fn ($t) => $t['source'].':'.str_pad($t['id'], 20, '0', STR_PAD_LEFT)) as $target) {
                $record = $service->record($target['source'], (int) $target['id'], true);
                $service->authorize($r->user(), $record);
            }
            foreach ($d['targets'] as $index => $target) {
                $slot = $start->copy()->addMinutes($index * $d['duration_minutes']);
                $service->assign($r->user(), $target['source'], (int) $target['id'], array_replace($d, ['batch_targets' => $d['targets'], 'expected_version' => $target['version'], 'starts_at' => $slot->toIso8601String(), 'ends_at' => $slot->copy()->addMinutes((int) $d['duration_minutes'])->toIso8601String(), 'request_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, $d['request_key'].'/'.$target['source'].'/'.$target['id'])->toString()]));
            }
        }, 3);

        return redirect()->route('coordination.index')->with('success', count($d['targets']).' assignment(s) saved. My work is updated for the selected crew.');
    }
}
