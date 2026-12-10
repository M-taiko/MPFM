<?php

namespace App\Domains\Packages\Http;

use App\Domains\Packages\Models\CoordinationGrant;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Packages\Services\PackageAccess;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PeopleController extends Controller
{
    public function index(Request $r, PackageAccess $access)
    {
        $ids = $access->departmentIds($r->user());
        abort_unless(count($ids), 403);
        $departments = Department::whereIn('id', $ids)->get();
        $r->validate(['department' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $selected = $r->integer('department') ?: $ids[0];
        abort_unless(in_array($selected, $ids), 403);
        $people = User::whereHas('appointments', fn ($q) => $q->where('department_id', $selected))->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('email', 'like', '%'.$r->q.'%')))->with(['appointments' => fn ($q) => $q->where('department_id', $selected)])->orderBy('name')->paginate(20)->withQueryString();
        $grants = CoordinationGrant::where('department_id', $selected)->whereNull('revoked_at')->with('user')->latest()->limit(40)->get();
        $packages = EquipmentPackage::where('department_id', $selected)->orderBy('name')->get();

        return view('packages.people', compact('departments', 'selected', 'people', 'grants', 'packages'));
    }

    public function store(Request $r, PackageAccess $access)
    {
        $d = $r->validate(['department_id' => 'required|integer|exists:departments,id', 'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email', 'password' => 'required|string|min:12|confirmed', 'job' => 'required|in:department_admin,supervisor,operator,assistant_operator,helper,coordinator']);
        abort_unless($access->admin($r->user(), $d['department_id']), 403);
        abort_if($d['job'] === 'department_admin' && ! $r->user()->isStrictAdmin(), 403);
        DB::transaction(function () use ($r, $d) {
            $u = User::create(['name' => $d['name'], 'email' => $d['email'], 'password' => $d['password'], 'department_id' => $d['department_id']]);
            DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $d['department_id'], 'job' => $d['job']]);
            app(OperationsAccess::class)->audit($r->user(), 'department.user.created', 'user', $u->id, ['department_id' => $d['department_id'], 'job' => $d['job']]);
        });

        return back()->with('success', 'User created in the selected department.');
    }

    public function appoint(Request $r, PackageAccess $access)
    {
        $d = $r->validate(['department_id' => 'required|integer|exists:departments,id', 'email' => 'required|email', 'job' => 'required|in:department_admin,supervisor,operator,assistant_operator,helper,coordinator']);
        abort_unless($access->admin($r->user(), $d['department_id']), 403);
        abort_if($d['job'] === 'department_admin' && ! $r->user()->isStrictAdmin(), 403);
        DB::transaction(function () use ($r, $d) {
            $u = User::where('email', $d['email'])->lockForUpdate()->firstOrFail();
            $existing = $u->appointments()->where('department_id', $d['department_id'])->first();
            abort_if(! $r->user()->isStrictAdmin() && ($u->isStrictAdmin() || $existing?->job === 'department_admin'), 403);
            if (PackageAssignment::where('user_id', $u->id)->whereHas('package', fn ($q) => $q->where('department_id', $d['department_id']))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists()) {
                throw ValidationException::withMessages(['job' => 'Complete or release package assignments before changing the department job.']);
            }DepartmentAppointment::updateOrCreate(['user_id' => $u->id, 'department_id' => $d['department_id']], ['job' => $d['job']]);
            app(OperationsAccess::class)->audit($r->user(), 'department.appointment.updated', 'user', $u->id, ['department_id' => $d['department_id'], 'job' => $d['job']]);
        });

        return back()->with('success', 'Department appointment saved.');
    }

    public function grant(Request $r, PackageAccess $access)
    {
        $d = $r->validate(['department_id' => 'required|integer|exists:departments,id', 'user_id' => 'required|integer|exists:users,id', 'equipment_package_id' => 'nullable|integer|exists:equipment_packages,id', 'capabilities' => 'required|array|min:1', 'capabilities.*' => Rule::in(['view', 'request_crew', 'deploy', 'coordinate']), 'starts_at' => 'required|date', 'ends_at' => 'nullable|date|after:starts_at']);
        abort_unless($access->admin($r->user(), $d['department_id']), 403);
        $u = User::findOrFail($d['user_id']);
        abort_unless($u->appointments()->where('department_id', $d['department_id'])->exists(), 422, 'Select a member of this department.');
        if (! empty($d['equipment_package_id'])) {
            abort_unless(EquipmentPackage::whereKey($d['equipment_package_id'])->where('department_id', $d['department_id'])->exists(), 422);
            if (in_array('coordinate', $d['capabilities'])) {
                throw ValidationException::withMessages(['capabilities' => 'Task coordination uses department scope. Use View, Crew requests or Deployment for a package-only grant.']);
            }
        }$d['starts_at'] = Carbon::parse($d['starts_at'], 'Asia/Dubai')->utc();
        $d['ends_at'] = isset($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc() : null;
        $d['capabilities'] = array_values(array_unique(array_merge(['view'], $d['capabilities'])));
        DB::transaction(function () use ($r, $d) {
            $g = CoordinationGrant::create($d + ['granted_by' => $r->user()->id]);
            app(OperationsAccess::class)->audit($r->user(), 'coordination.granted', 'user', $d['user_id'], ['grant_id' => $g->id, 'department_id' => $d['department_id']]);
        });

        return back()->with('success', 'Coordination delegation saved. The department job is unchanged.');
    }

    public function revoke(Request $r, CoordinationGrant $grant, PackageAccess $access)
    {
        abort_unless($access->admin($r->user(), $grant->department_id), 403);
        $grant->update(['revoked_at' => now()]);
        app(OperationsAccess::class)->audit($r->user(),'coordination.revoked','user',$grant->user_id,['grant_id' => $grant->id]);

        return back()->with('success','Delegation revoked.');
    }
}
