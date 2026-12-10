<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OperationReservation;
use App\Models\OperationTeam;
use App\Models\OperationTeamMember;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Models\WorkAssignment;
use App\Services\CoordinationAccess;
use App\Services\OperationsAccess;
use App\Services\QuickOptions;
use App\Services\WorkAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\InputBag;

class TeamsController extends Controller
{
    private function manage(OperationTeam $team): void
    {
        abort_if(config('packages.enabled') && $team->equipment_package_id, 422, 'Manage this crew through its equipment package and crew change approvals.');
        abort_unless(app(CoordinationAccess::class)->team(auth()->user(), $team), 403);
        abort_if($team->archived_at, 422, 'This team is archived.');
    }

    public function index()
    {
        abort_unless(app(CoordinationAccess::class)->enter(auth()->user()), 403);

        return redirect()->route('coordination.index', ['tab' => 'teams']);
    }

    public function appointment(Request $r, OperationsAccess $access)
    {
        abort_unless($r->user()->isStrictAdmin(), 403);
        $d = $r->validate(['user_id' => 'required|exists:users,id', 'department_id' => ['required', Rule::exists('departments', 'id')->where('is_active', true)->whereNull('deleted_at')], 'job' => 'required|in:coordinator,supervisor,operator,assistant_operator,remove']);
        DB::transaction(function () use ($d, $r, $access) {
            $user = User::whereKey($d['user_id'])->lockForUpdate()->firstOrFail();
            if ($d['job'] !== 'supervisor' && OperationTeam::where('supervisor_id', $user->id)->where('department_id', $d['department_id'])->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['job' => 'Reassign or remove this supervisor’s teams before changing their appointment.']);
            }
            if (in_array($d['job'], ['supervisor', 'coordinator']) && $user->teamMemberships()->whereNull('released_at')->exists()) {
                throw ValidationException::withMessages(['job' => 'Release active operator memberships before appointing this user as supervisor.']);
            }
            if ($d['job'] === 'remove') {
                DepartmentAppointment::where('user_id', $user->id)->where('department_id', $d['department_id'])->delete();
            } else {
                DepartmentAppointment::updateOrCreate(['user_id' => $user->id, 'department_id' => $d['department_id']], ['job' => $d['job']]);
            }
            $access->audit($r->user(), 'appointment.updated', 'user', $user->id, $d);
        });

        return back()->with('success', 'Department appointment updated.');
    }

    public function store(Request $r, OperationsAccess $access)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'department_id' => 'required|exists:departments,id', 'supervisor_id' => 'nullable|exists:users,id']);
        $dept = Department::active()->findOrFail($d['department_id']);
        $actor = $r->user();
        $coordination = app(CoordinationAccess::class);
        abort_unless($coordination->department($actor, $dept->id), 403);
        $supervisor = $coordination->coordinates($actor, $dept->id) ? User::findOrFail($d['supervisor_id'] ?? $actor->id) : $actor;
        abort_unless($supervisor->supervises($dept->code), 422, 'Select a supervisor appointed to this department.');
        $team = DB::transaction(function () use ($d, $supervisor, $dept, $access, $actor) {
            $supervisor = User::whereKey($supervisor->id)->lockForUpdate()->firstOrFail();
            abort_unless($supervisor->supervises($dept->code), 422, 'Select an appointed supervisor.');
            $team = OperationTeam::create(['name' => $d['name'], 'department_id' => $dept->id, 'supervisor_id' => $supervisor->id]);
            $access->audit($actor, 'team.created', 'team', $team->id, ['department_id' => $dept->id]);

            return $team;
        });

        if ($r->header('X-Quick-Option') === 'team') {
            return response()->json(['option' => app(QuickOptions::class)->result($team, 'team')], 201);
        }

        return redirect()->route('teams.show', $team)->with('success', 'Team created. Add your crew below.');
    }

    public function member(Request $r, OperationTeam $team, OperationsAccess $access)
    {
        $this->manage($team);
        if ($r->has('user_ids')) {
            $bulk = $r->validate(['user_ids' => 'required|array|min:1|max:20', 'user_ids.*' => 'integer|distinct|exists:users,id', 'job' => 'required|in:operator,assistant_operator', 'capabilities' => 'required|array|min:1', 'capabilities.*' => Rule::in(array_keys(config('operations.capabilities')))]);
            DB::transaction(function () use ($r, $team, $access, $bulk) {
                foreach ($bulk['user_ids'] as $id) {
                    $copy = $r->duplicate(null, ['user_id' => $id, 'job' => $bulk['job'], 'capabilities' => $bulk['capabilities']]);
                    $copy->setJson(new InputBag(['user_id' => $id, 'job' => $bulk['job'], 'capabilities' => $bulk['capabilities']]));
                    $this->member($copy, $team, $access);
                }
            }, 3);

            return back()->with('success', count($bulk['user_ids']).' members added.');
        }
        $d = $r->validate(['user_id' => 'nullable|required_without:name|exists:users,id', 'name' => 'nullable|required_without:user_id|string|max:255', 'email' => 'nullable|required_without:user_id|email|max:255|unique:users,email', 'password' => 'nullable|required_without:user_id|string|min:12|confirmed', 'job' => 'required|in:operator,assistant_operator', 'capabilities' => 'required|array|min:1', 'capabilities.*' => ['required', Rule::in(array_keys(config('operations.capabilities')))]]);
        DB::transaction(function () use ($d, $team, $r, $access) {
            $team = OperationTeam::whereKey($team->id)->lockForUpdate()->firstOrFail();
            $this->manage($team);
            $user = isset($d['user_id']) ? User::whereKey($d['user_id'])->lockForUpdate()->firstOrFail() : User::create(['name' => $d['name'], 'email' => $d['email'], 'password' => $d['password'], 'department_id' => $team->department_id]);
            abort_if($user->isStrictAdmin() || $user->isFullAccess() || $user->roles()->whereIn('name', array_merge(config('operations.office_roles'), ['mpfm_supervisor', 'department_supervisor', 'department_manager', 'supervisor']))->exists() || $user->appointments()->whereIn('job', ['supervisor', 'coordinator'])->exists(), 422, 'Select an operator or assistant account.');
            if ($user->teamMemberships()->whereNull('released_at')->exists()) {
                throw ValidationException::withMessages(['user_id' => 'This user is already assigned. Release them first.']);
            }
            // Capabilities are limited to this team and department; never grant global Spatie roles.
            $member = $team->members()->create(['user_id' => $user->id, 'job' => $d['job'], 'capabilities' => array_values(array_unique(array_merge(['view'], $d['capabilities'])))]);
            $access->audit($r->user(), 'member.assigned', 'team', $team->id, ['membership_id' => $member->id, 'user_id' => $user->id, 'job' => $d['job'], 'capabilities' => $member->capabilities]);
        });

        return back()->with('success', 'Member assigned. The account can sign in using its email and password.');
    }

    public function permissions(Request $r, OperationTeam $team, OperationTeamMember $member, OperationsAccess $access)
    {
        $this->manage($team);
        abort_unless($member->operation_team_id == $team->id && ! $member->released_at, 404);
        $d = $r->validate(['capabilities' => 'required|array', 'capabilities.*' => Rule::in(array_keys(config('operations.capabilities')))]);
        DB::transaction(function () use ($r, $team, $member, $d, $access) {
            $team = OperationTeam::whereKey($team->id)->lockForUpdate()->firstOrFail();
            $this->manage($team);
            User::whereKey($member->user_id)->lockForUpdate()->firstOrFail();
            $member->refresh();
            abort_if($member->released_at, 422, 'Member already released.');
            if (! in_array('record', $d['capabilities'])) {
                app(WorkAssignmentService::class)->assertMemberIdle($member->user_id, $team->department_id);
            }
            $member->update(['capabilities' => array_values(array_unique(array_merge(['view'], $d['capabilities'])))]);
            $access->audit($r->user(), 'member.permissions', 'team', $team->id, ['member_id' => $member->id, 'capabilities' => $member->capabilities]);
        });

        return back()->with('success', 'Team permissions updated.');
    }

    public function release(Request $r, OperationTeam $team, OperationTeamMember $member, OperationsAccess $access)
    {
        $this->manage($team);
        abort_unless($member->operation_team_id == $team->id && ! $member->released_at, 404);
        DB::transaction(function () use ($r, $team, $member, $access) {
            $team = OperationTeam::whereKey($team->id)->lockForUpdate()->firstOrFail();
            $this->manage($team);
            User::whereKey($member->user_id)->lockForUpdate()->firstOrFail();
            $member->refresh();
            abort_if($member->released_at, 422, 'Member already released.');
            app(WorkAssignmentService::class)->assertMemberIdle($member->user_id, $team->department_id);
            if (TVTestRequestWell::where('team_id', $team->id)->where(fn ($q) => $q->where('operator_id', $member->user_id)->orWhere('assistant_id', $member->user_id))->whereIn('status', ['pending', 'in_progress', 'rejected'])->whereHas('request', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))->exists()) {
                throw ValidationException::withMessages(['release' => 'Reassign active tests before releasing this member.']);
            }
            if (OperationReservation::where('operator_id', $member->user_id)->where('status', 'confirmed')->where('ends_at', '>', now())->where('department_id', $team->department_id)->exists()) {
                throw ValidationException::withMessages(['release' => 'Cancel or reassign upcoming reservations before releasing this member.']);
            }
            $member->update(['released_at' => now()]);
            $access->audit($r->user(), 'member.released', 'team', $team->id, ['member_id' => $member->id, 'user_id' => $member->user_id]);
        });

        return back()->with('success', 'Member released. Team permissions removed; work history preserved.');
    }

    public function show(Request $r, OperationTeam $team)
    {
        abort_unless(app(CoordinationAccess::class)->team($r->user(), $team), 403);
        if (config('packages.enabled') && $team->equipment_package_id) {
            return redirect()->route('packages.show', [$team->equipment_package_id, 'tab' => 'crew']);
        }
        $r->validate(['q' => 'nullable|string|max:100']);
        $team->load(['department', 'supervisor', 'activeMembers.user']);
        $available = User::whereDoesntHave('teamMemberships', fn ($q) => $q->whereNull('released_at'))->whereDoesntHave('appointments', fn ($q) => $q->whereIn('job', ['supervisor', 'coordinator']))->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', array_merge(config('operations.office_roles'), ['full_access', 'mpfm_supervisor', 'department_supervisor', 'department_manager', 'supervisor'])))->when($r->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$r->q.'%')->orWhere('email', 'like', '%'.$r->q.'%')))->orderBy('name')->paginate(12)->withQueryString();
        $supervisors = User::whereHas('appointments', fn ($q) => $q->where('department_id', $team->department_id)->where('job', 'supervisor'))->orderBy('name')->get();
        $history = $team->members()->whereNotNull('released_at')->with('user')->latest('released_at')->paginate(10, ['*'], 'history_page');
        $assignments = WorkAssignment::with('actor')->where('team_id', $team->id)->latest()->paginate(10, ['*'], 'work_page');

        $audits = DB::table('operation_audits as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->where('a.subject_type', 'team')->where('a.subject_id', $team->id)->select('a.event', 'a.created_at', 'u.name as actor')->orderByDesc('a.id')->limit(30)->get();

        return view('teams.show', compact('team', 'available', 'supervisors', 'history', 'assignments', 'audits'));
    }

    public function update(Request $r, OperationTeam $team, OperationsAccess $audit)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'supervisor_id' => 'required|exists:users,id']);
        DB::transaction(function () use ($r, $team, $audit, $d) {
            $team = OperationTeam::whereKey($team->id)->lockForUpdate()->firstOrFail();
            $this->manage($team);
            if ((int) $d['supervisor_id'] !== (int) $team->supervisor_id) {
                abort_unless(app(CoordinationAccess::class)->coordinates($r->user(), $team->department_id), 403);
                $this->teamIdle($team);
                abort_unless(User::findOrFail($d['supervisor_id'])->supervises($team->department->code), 422, 'Select a supervisor appointed to this department.');
            }
            $before = $team->only(['name', 'supervisor_id']);
            $team->update($d);
            $audit->audit($r->user(), 'team.updated', 'team', $team->id, ['before' => $before, 'after' => $d, 'department_id' => $team->department_id]);
        });

        return back()->with('success', 'Team updated.');
    }

    private function teamIdle(OperationTeam $team): void
    {
        foreach (WorkAssignment::where('team_id', $team->id)->whereNull('ended_at')->get() as $a) {
            if (app(WorkAssignmentService::class)->open($a->source, $a->source_id)) {
                throw ValidationException::withMessages(['team' => 'Hand over active work before archiving or changing the supervisor.']);
            }
        }
        if (TVTestRequestWell::where('team_id', $team->id)->whereIn('status', ['pending', 'in_progress', 'rejected', 'submitted'])->whereHas('request', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))->exists()) {
            throw ValidationException::withMessages(['team' => 'Hand over active well tests first.']);
        }
    }

    public function archive(Request $r, OperationTeam $team, OperationsAccess $audit)
    {
        DB::transaction(function () use ($r, $team, $audit) {
            $team = OperationTeam::whereKey($team->id)->lockForUpdate()->firstOrFail();
            $this->manage($team);
            $this->teamIdle($team);
            $members = $team->activeMembers()->orderBy('user_id')->get();
            User::whereIn('id', $members->pluck('user_id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($members as $m) {
                app(WorkAssignmentService::class)->assertMemberIdle($m->user_id, $team->department_id);
                if (OperationReservation::where('operator_id', $m->user_id)->where('status', 'confirmed')->where('ends_at', '>', now())->exists()) {
                    throw ValidationException::withMessages(['team' => 'Reassign upcoming reservations first.']);
                }
            }
            $team->activeMembers()->update(['released_at' => now()]);
            $team->update(['archived_at' => now()]);
            $audit->audit($r->user(), 'team.archived', 'team', $team->id, ['department_id' => $team->department_id]);
        });

        return redirect()->route('coordination.index', ['tab' => 'teams'])->with('success', 'Team archived. Accounts and work history are preserved.');
    }
}
