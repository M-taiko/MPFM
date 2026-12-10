<?php

namespace App\Domains\Packages\Services;

use App\Domains\Packages\Models\CrewChangeRequest;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Services\OperationsAccess;
use App\Services\WorkAssignmentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** All assignment periods are half-open UTC intervals: [start, end). */
class PackageRoster
{
    public function assign(User $actor, EquipmentPackage $package, User $person, string $job, Carbon $start, ?Carbon $end, string $reason): PackageAssignment
    {
        abort_unless(app(PackageAccess::class)->admin($actor, $package->department_id), 403);

        return DB::transaction(function () use ($actor, $package, $person, $job, $start, $end, $reason) {
            User::whereKey($person->id)->lockForUpdate()->firstOrFail();
            $package = EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            if ($package->status === 'inactive') {
                throw ValidationException::withMessages(['package' => 'Activate the package before assigning crew.']);
            }
            abort_unless(app(PackageAccess::class)->admin($actor, $package->department_id), 403);
            if (! in_array($job, ['supervisor', 'operator', 'assistant_operator', 'helper']) || ($end && $end->lte($start)) || trim($reason) === '') {
                throw ValidationException::withMessages(['assignment' => 'Choose a valid job, period and reason.']);
            }
            if (! $person->appointments()->where('department_id', $package->department_id)->exists()) {
                throw ValidationException::withMessages(['user_id' => 'Appoint this person to the package department first.']);
            }
            $conflict = PackageAssignment::where('user_id', $person->id)->when($end, fn ($q) => $q->where('starts_at', '<', $end))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['user_id' => 'This person has an overlapping package assignment.']);
            }
            if ($job === 'supervisor' && $package->assignments()->where('job', 'supervisor')->when($end, fn ($q) => $q->where('starts_at', '<', $end))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))->exists()) {
                throw ValidationException::withMessages(['job' => 'This package already has a supervisor during that period.']);
            }
            if ($job === 'supervisor' && ! $person->appointments()->where('department_id', $package->department_id)->whereIn('job', ['supervisor', 'department_admin'])->exists()) {
                throw ValidationException::withMessages(['job' => 'Appoint this person as supervisor in this department first.']);
            }
            if ($person->teamMemberships()->whereNull('released_at')->whereHas('team', fn ($q) => $q->whereNull('equipment_package_id')->whereNull('archived_at'))->exists()) {
                throw ValidationException::withMessages(['user_id' => 'Release this person from their legacy team before assigning a package.']);
            }
            $a = $package->assignments()->create(['user_id' => $person->id, 'job' => $job, 'starts_at' => $start, 'ends_at' => $end, 'reason' => $reason, 'approved_by' => $actor->id]);
            app(OperationsAccess::class)->audit($actor, 'package.person.assigned', 'package', $package->id, ['assignment_id' => $a->id, 'user_id' => $person->id, 'starts_at' => $start->toIso8601String(), 'ends_at' => $end?->toIso8601String()]);

            app(PackageTeams::class)->sync($package);
            app(PackageAlerts::class)->send([$person->id], 'Package assignment confirmed', $package->name.' · '.$job.' · starts '.$start->copy()->timezone('Asia/Dubai')->format('d M Y H:i'));

            return $a;
        }, 3);
    }

    public function release(User $actor, PackageAssignment $assignment, Carbon $at, string $reason): void
    {
        abort_unless(app(PackageAccess::class)->admin($actor, $assignment->package->department_id), 403);
        DB::transaction(function () use ($actor, $assignment, $at, $reason) {
            User::whereKey($assignment->user_id)->lockForUpdate()->firstOrFail();
            $assignment = PackageAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($at->lte($assignment->starts_at) || ($assignment->ends_at && $at->gt($assignment->ends_at))) {
                throw ValidationException::withMessages(['effective_at' => 'Release must fall inside the assignment period.']);
            }
            if (DB::table('approved_workdays')->where('package_assignment_id', $assignment->id)->where('work_date', '>=', $at->copy()->timezone('Asia/Dubai')->toDateString())->exists()) {
                throw ValidationException::withMessages(['effective_at' => 'Approved days exist at or after this date. Review them before changing the period.']);
            }
            app(WorkAssignmentService::class)->assertMemberIdle($assignment->user_id, $assignment->package->department_id);
            if (TVTestRequestWell::where('supervisor_id', $assignment->user_id)->whereIn('status', ['pending', 'in_progress', 'submitted', 'rejected'])->whereHas('request', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))->exists()) {
                throw ValidationException::withMessages(['assignment' => 'Hand over the supervisor active well tests first.']);
            }
            $assignment->update(['ends_at' => $at]);
            app(PackageTeams::class)->sync($assignment->package);
            app(PackageAlerts::class)->send([$assignment->user_id], 'Package release scheduled', $assignment->package->name.' · '.$at->copy()->timezone('Asia/Dubai')->format('d M Y H:i'));
            app(OperationsAccess::class)->audit($actor, 'package.person.released', 'package', $assignment->equipment_package_id, ['assignment_id' => $assignment->id, 'reason' => $reason, 'ends_at' => $at->toIso8601String()]);
        }, 3);
    }

    public function request(User $actor, EquipmentPackage $package, array $data): CrewChangeRequest
    {
        abort_unless(app(PackageAccess::class)->allows($actor, $package, 'request_crew'), 403);

        $data = Validator::make($data, ['user_id' => 'required|integer|exists:users,id', 'action' => 'required|in:add,release,transfer', 'job' => 'required_if:action,add,transfer|nullable|in:supervisor,operator,assistant_operator,helper', 'effective_at' => 'required|date', 'ends_at' => 'nullable|date|after:effective_at', 'reason' => 'required|string|min:5|max:2000', 'target_package_id' => 'required_if:action,transfer|nullable|integer|exists:equipment_packages,id'])->validate();
        if (! User::findOrFail($data['user_id'])->appointments()->where('department_id', $package->department_id)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'Select a person in this department.']);
        }

        return DB::transaction(function () use ($actor, $package, $data) {
            $r = CrewChangeRequest::create(array_merge($data, ['equipment_package_id' => $package->id, 'requested_by' => $actor->id, 'status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null]));
            app(OperationsAccess::class)->audit($actor, 'package.crew.requested', 'package', $package->id, ['request_id' => $r->id]);

            app(PackageAlerts::class)->send(app(PackageAlerts::class)->admins($package->department_id), 'Crew change awaiting approval', $package->name.' · request #'.$r->id);

            return $r;
        });
    }

    public function decide(User $actor, CrewChangeRequest $request, bool $approve, string $note): void
    {
        abort_unless(app(PackageAccess::class)->admin($actor, $request->package->department_id), 403);
        DB::transaction(function () use ($actor, $request, $approve, $note) {
            $request = CrewChangeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'This request has already been decided.']);
            }
            if ($request->requested_by === $actor->id) {
                throw ValidationException::withMessages(['request' => 'An independent administrator must review this request.']);
            }
            if (trim($note) === '') {
                throw ValidationException::withMessages(['review_note' => 'Record the decision reason.']);
            }
            if ($approve) {
                $person = User::findOrFail($request->user_id);
                if ($request->action === 'add') {
                    $this->assign($actor, $request->package, $person, $request->job, $request->effective_at, $request->ends_at, $request->reason);
                } elseif (in_array($request->action, ['release', 'transfer'])) {
                    $assignment = $request->package->assignments()->where('user_id', $person->id)->where('starts_at', '<', $request->effective_at)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $request->effective_at))->firstOrFail();
                    if ($request->action === 'transfer') {
                        $target = EquipmentPackage::findOrFail($request->target_package_id);
                        abort_unless($target->department_id === $request->package->department_id, 422, 'Transfers must stay within the same department. Release and reappoint for a cross-department move.');
                        abort_unless(app(PackageAccess::class)->admin($actor, $target->department_id), 403);
                    }
                    $this->release($actor, $assignment, $request->effective_at, $request->reason);
                    if ($request->action === 'transfer') {
                        $this->assign($actor, $target, $person, $request->job, $request->effective_at, $request->ends_at, $request->reason);
                    }
                } else {
                    throw ValidationException::withMessages(['action' => 'Unsupported crew change.']);
                }
            }
            app(PackageAlerts::class)->send([$request->requested_by, $request->user_id], 'Crew request '.($approve ? 'approved' : 'rejected'), $request->package->name.' · '.$note);
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note]);
            app(OperationsAccess::class)->audit($actor, 'package.crew.'.$request->status, 'package', $request->equipment_package_id, ['request_id' => $request->id, 'reason' => $note]);
        }, 3);
    }
}
