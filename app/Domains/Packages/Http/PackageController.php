<?php

namespace App\Domains\Packages\Http;

use App\Domains\Packages\Models\ApprovedWorkday;
use App\Domains\Packages\Models\CrewChangeRequest;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Packages\Models\PackageAttendance;
use App\Domains\Packages\Models\WorkdayPolicy;
use App\Domains\Packages\Services\PackageAccess;
use App\Domains\Packages\Services\PackageAlerts;
use App\Domains\Packages\Services\PackageDeploymentService;
use App\Domains\Packages\Services\PackageRoster;
use App\Domains\Packages\Services\PackageTeams;
use App\Domains\Packages\Services\WorkdayCalculator;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PackageController extends Controller
{
    public function update(Request $r, EquipmentPackage $package, PackageAccess $access)
    {
        abort_unless($access->admin($r->user(), $package->department_id), 403);
        $d = $r->validate(['name' => 'required|string|max:160', 'status' => 'required|in:available,maintenance,inactive', 'notes' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($r, $package, $d) {
            $package = EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            if ($d['status'] === 'inactive' && $package->assignments()->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists()) {
                throw ValidationException::withMessages(['status' => 'Release current and future crew assignments before deactivating the package.']);
            }$package->update($d);
            app(PackageTeams::class)->sync($package);
            app(OperationsAccess::class)->audit($r->user(), 'package.updated', 'package', $package->id, $d);
        });

        return back()->with('success', 'Package details updated.');
    }

    public function policy(Request $r, EquipmentPackage $package, PackageAccess $access)
    {
        abort_unless($access->admin($r->user(), $package->department_id), 403);
        $d = $r->validate(['effective_on' => 'required|date_format:Y-m-d|after_or_equal:today', 'basis' => 'required|in:attendance,assignment', 'travel_factor' => 'required|numeric|between:0,1', 'standby_factor' => 'required|numeric|between:0,1', 'partial_day' => 'required|in:prorated,full']);
        DB::transaction(function () use ($r, $package, $d) {
            Department::whereKey($package->department_id)->lockForUpdate()->firstOrFail();
            if (WorkdayPolicy::where('department_id', $package->department_id)->whereDate('effective_on', $d['effective_on'])->exists()) {
                throw ValidationException::withMessages(['effective_on' => 'A policy already exists for this date. Choose a later effective date.']);
            }WorkdayPolicy::create($d + ['department_id' => $package->department_id, 'timezone' => 'Asia/Dubai', 'created_by' => $r->user()->id]);
        });

        return back()->with('success', 'New effective-dated department workday policy saved.');
    }

    public function attendance(Request $r, EquipmentPackage $package, PackageAssignment $assignment, PackageAccess $access)
    {
        abort_unless($assignment->equipment_package_id === $package->id, 404);
        abort_unless($access->allows($r->user(), $package, 'attendance'), 403);
        $d = $r->validate(['work_date' => 'required|date_format:Y-m-d|before_or_equal:today', 'category' => 'required|in:work,travel,standby,leave,absent', 'fraction' => 'required|numeric|gt:0|lte:1', 'notes' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($r, $assignment, $d) {
            User::whereKey($assignment->user_id)->lockForUpdate()->firstOrFail();
            if (ApprovedWorkday::where('package_assignment_id', $assignment->id)->whereDate('work_date', $d['work_date'])->exists()) {
                throw ValidationException::withMessages(['work_date' => 'Approved attendance cannot be changed.']);
            }$start = Carbon::parse($d['work_date'], 'Asia/Dubai')->utc();
            $end = $start->copy()->addDay();
            if ($assignment->starts_at->gte($end) || ($assignment->ends_at && $assignment->ends_at->lte($start))) {
                throw ValidationException::withMessages(['work_date' => 'Date is outside the assignment.']);
            }PackageAttendance::updateOrCreate(['package_assignment_id' => $assignment->id, 'work_date' => $d['work_date']], $d + ['recorded_by' => $r->user()->id]);
        });

        return back()->with('success', 'Attendance saved.');
    }

    public function approveDay(Request $r, EquipmentPackage $package, PackageAssignment $assignment, WorkdayCalculator $calculator)
    {
        abort_unless($assignment->equipment_package_id === $package->id, 404);
        $d = $r->validate(['work_date' => 'required|date_format:Y-m-d|before_or_equal:today']);
        $calculator->approve($r->user(), $assignment, $d['work_date']);

        return back()->with('success', 'Workday approved with its policy snapshot.');
    }

    public function equipment(Request $r, EquipmentPackage $package, PackageDeploymentService $service)
    {
        $d = $r->validate(['test_vessel_id' => 'required|integer|exists:test_vessels,id', 'starts_at' => 'required|date', 'ends_at' => 'nullable|date|after:starts_at']);
        $service->attachEquipment($r->user(), $package, TestVessel::findOrFail($d['test_vessel_id']), Carbon::parse($d['starts_at'], 'Asia/Dubai')->utc(), isset($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc() : null);

        return back()->with('success', 'Equipment added to the package.');
    }

    public function closePeriod(Request $r, EquipmentPackage $package, string $kind, int $period, PackageAccess $access)
    {
        abort_unless($access->admin($r->user(), $package->department_id) || ($kind === 'deployment' && $access->allows($r->user(), $package, 'deploy')), 403);
        $d = $r->validate(['ends_at' => 'required|date']);
        $table = match ($kind) {
            'deployment' => 'package_deployments','equipment' => 'package_equipment',default => abort(404)
        };
        DB::transaction(function () use ($r, $package, $table, $period, $d) {
            EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            $row = DB::table($table)->where('id', $period)->where('equipment_package_id', $package->id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->ends_at, 422, 'This period is already closed.');
            $end = Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc();
            abort_unless($end->gt(Carbon::parse($row->starts_at, 'UTC')), 422, 'End must be after start.');
            DB::table($table)->where('id', $period)->update(['ends_at' => $end, 'updated_at' => now()]);
            app(OperationsAccess::class)->audit($r->user(), 'package.period.closed', 'package', $package->id, ['table' => $table, 'period' => $period, 'ends_at' => $end->toIso8601String()]);
        });

        return back()->with('success', 'Period closed; history retained.');
    }

    public function assignDirect(Request $r, EquipmentPackage $package, PackageRoster $roster)
    {
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id', 'job' => 'required|in:supervisor,operator,assistant_operator,helper', 'starts_at' => 'required|date', 'ends_at' => 'nullable|date|after:starts_at', 'reason' => 'required|string|min:5|max:2000']);
        $roster->assign($r->user(), $package, User::findOrFail($d['user_id']), $d['job'], Carbon::parse($d['starts_at'], 'Asia/Dubai')->utc(), isset($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc() : null, $d['reason']);

        return back()->with('success', 'Crew member assigned.');
    }

    public function createEquipment(Request $r, EquipmentPackage $package, PackageAccess $access)
    {
        abort_unless($access->admin($r->user(), $package->department_id), 403);
        $d = $r->validate(['name' => 'required|string|max:160', 'code' => 'required|string|max:60|unique:test_vessels,code', 'equipment_type' => ['required', Rule::in(array_keys(TestVessel::TYPES))]]);
        DB::transaction(function () use ($r, $package, $d) {
            $equipment = TestVessel::create($d + ['department_id' => $package->department_id, 'status' => 'active']);
            app(PackageDeploymentService::class)->attachEquipment($r->user(), $package, $equipment, now(), null);
        });

        return back()->with('success', 'Equipment created and allocated to this package.');
    }

    public function permissions(Request $r, EquipmentPackage $package, PackageAssignment $assignment, PackageAccess $access)
    {
        abort_unless($assignment->equipment_package_id === $package->id, 404);
        abort_unless($access->admin($r->user(), $package->department_id) || $access->allows($r->user(), $package, 'attendance'), 403);
        abort_if($assignment->job === 'supervisor', 422, 'Supervisor permissions are defined by the department appointment.');
        $d = $r->validate(['capabilities' => 'required|array|min:1', 'capabilities.*' => Rule::in(['view', 'record', 'simulate', 'prepare_report', 'compare'])]);
        abort_if($assignment->job === 'helper' && array_diff($d['capabilities'], ['view']), 422, 'Helpers have view access only.');
        DB::transaction(function () use ($r, $package, $assignment, $d) {
            User::whereKey($assignment->user_id)->lockForUpdate()->firstOrFail();
            $assignment->update(['capabilities' => array_values(array_unique(array_merge(['view'], $d['capabilities'])))]);
            app(PackageTeams::class)->sync($package);
            app(OperationsAccess::class)->audit($r->user(), 'package.permissions.updated', 'package', $package->id, ['assignment_id' => $assignment->id, 'capabilities' => $assignment->capabilities]);
            app(PackageAlerts::class)->send([$assignment->user_id], 'Package permissions updated', $package->name);
        });

        return back()->with('success', 'Crew permissions updated.');
    }

    public function index(Request $r, PackageAccess $access)
    {
        $departments = Department::active()->whereIn('id', $access->departmentIds($r->user()))->get();
        $r->validate(['department' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $packages = $access->visible($r->user())->with('department')->when($r->filled('department'), fn ($q) => $q->where('department_id', $r->department))->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('code', 'like', '%'.$r->q.'%')))->latest()->paginate(20)->withQueryString();

        return view('packages.index', compact('packages', 'departments'));
    }

    public function store(Request $r, PackageAccess $access)
    {
        $d = $r->validate(['department_id' => 'required|integer|exists:departments,id', 'name' => 'required|string|max:160', 'code' => 'required|string|max:60|unique:equipment_packages,code']);
        abort_unless($access->admin($r->user(), $d['department_id']), 403);
        $p = EquipmentPackage::create($d);

        return redirect()->route('packages.show', $p)->with('success', 'Equipment package created.');
    }

    public function show(Request $r, EquipmentPackage $package, PackageAccess $access)
    {
        abort_unless($access->allows($r->user(), $package), 403);
        $admin = $access->admin($r->user(), $package->department_id);
        $canRequest = $access->allows($r->user(), $package, 'request_crew');
        $r->validate(['tab' => 'nullable|in:overview,crew,equipment,deployments,attendance,requests,settings', 'day' => 'nullable|date_format:Y-m-d']);
        $day = $r->input('day', now('Asia/Dubai')->toDateString());
        $tab = $r->input('tab', 'overview');
        $crew = $package->assignments()->with('user')->latest('starts_at')->paginate(20)->withQueryString();
        $activeCrew = $package->assignments()->with('user')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get();
        $periodStart = Carbon::parse($day, 'Asia/Dubai')->utc();
        $periodEnd = $periodStart->copy()->addDay();
        $dayCrew = $package->assignments()->with('user')->where('starts_at', '<', $periodEnd)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $periodStart))->get();
        $attendance = PackageAttendance::whereIn('package_assignment_id', $dayCrew->pluck('id'))->whereDate('work_date', $day)->get()->keyBy('package_assignment_id');
        $approved = ApprovedWorkday::whereIn('package_assignment_id', $dayCrew->pluck('id'))->whereDate('work_date', $day)->get()->keyBy('package_assignment_id');
        $totals = ApprovedWorkday::join('package_assignments as pa', 'pa.id', '=', 'approved_workdays.package_assignment_id')->join('users', 'users.id', '=', 'pa.user_id')->where('pa.equipment_package_id', $package->id)->select('users.id', 'users.name')->selectRaw('SUM(days) as days')->groupBy('users.id', 'users.name')->orderBy('users.name')->get();
        $equipment = DB::table('package_equipment as pe')->join('test_vessels as e', 'e.id', '=', 'pe.test_vessel_id')->where('pe.equipment_package_id', $package->id)->select('pe.*', 'e.name', 'e.code')->orderByDesc('pe.starts_at')->paginate(20, ['*'], 'equipment_page')->withQueryString();
        $equipmentOptions = TestVessel::where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $package->department_id))->orderBy('name')->limit(300)->get();
        $targets = EquipmentPackage::where('department_id', $package->department_id)->whereKeyNot($package->id)->get();
        $canAttendance = $access->allows($r->user(), $package, 'attendance');
        $canDeploy = $access->allows($r->user(), $package, 'deploy');
        $team = $package->team;
        $requests = CrewChangeRequest::with(['person', 'requester'])->where('equipment_package_id', $package->id)->orderByRaw("CASE WHEN status='pending' THEN 0 ELSE 1 END")->latest()->paginate(20, ['*'], 'requests_page')->withQueryString();
        $pendingCount = CrewChangeRequest::where('equipment_package_id', $package->id)->where('status', 'pending')->count();
        $people = User::whereHas('appointments', fn ($q) => $q->where('department_id', $package->department_id))->orderBy('name')->limit(300)->get(['id', 'name']);
        $sites = Tower::with('oilField')->orderBy('name')->limit(300)->get(['id', 'name', 'oil_field_id']);
        $deployments = $package->deployments()->with('site')->latest('starts_at')->paginate(20, ['*'], 'deployments_page')->withQueryString();
        $policy = WorkdayPolicy::where('department_id', $package->department_id)->latest('effective_on')->first();

        return view('packages.show', compact('pendingCount', 'tab', 'day', 'activeCrew', 'dayCrew', 'attendance', 'approved', 'totals', 'equipment', 'equipmentOptions', 'targets', 'canAttendance', 'canDeploy', 'team', 'package', 'admin', 'canRequest', 'crew', 'requests', 'people', 'sites', 'deployments', 'policy'));
    }

    public function crew(Request $r, EquipmentPackage $package, PackageRoster $roster)
    {
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id', 'action' => 'required|in:add,release,transfer', 'target_package_id' => 'nullable|required_if:action,transfer|integer|exists:equipment_packages,id', 'job' => 'required_if:action,add,transfer|nullable|in:supervisor,operator,assistant_operator,helper', 'effective_at' => 'required|date', 'ends_at' => 'nullable|date|after:effective_at', 'reason' => 'required|string|min:5|max:2000']);
        $d['effective_at'] = Carbon::parse($d['effective_at'], 'Asia/Dubai')->utc();
        $d['ends_at'] = isset($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc() : null;
        $roster->request($r->user(), $package, $d);

        return back()->with('success', 'Crew change submitted for independent approval.');
    }

    public function decision(Request $r, EquipmentPackage $package, CrewChangeRequest $change, PackageRoster $roster)
    {
        abort_unless($change->equipment_package_id === $package->id, 404);
        $d = $r->validate(['decision' => 'required|in:approve,reject', 'review_note' => 'required|string|min:5|max:2000']);
        $roster->decide($r->user(), $change, $d['decision'] === 'approve', $d['review_note']);

        return back()->with('success', 'Crew request reviewed.');
    }

    public function deploy(Request $r, EquipmentPackage $package, PackageDeploymentService $service)
    {
        $d = $r->validate(['tower_id' => 'required|integer|exists:towers,id', 'environment' => 'required|in:onshore,offshore', 'starts_at' => 'required|date', 'ends_at' => 'nullable|date|after:starts_at', 'notes' => 'nullable|string|max:2000']);
        $service->deploy($r->user(), $package, Tower::findOrFail($d['tower_id']), $d['environment'], Carbon::parse($d['starts_at'],'Asia/Dubai')->utc(), isset($d['ends_at']) ? Carbon::parse($d['ends_at'],'Asia/Dubai')->utc() : null, $d['notes'] ?? '');

        return back()->with('success','Package deployment recorded.');
    }
}
