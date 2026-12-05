<?php

namespace App\Http\Controllers;

use App\Models\EquipmentCertificate;
use App\Models\OilField;
use App\Models\OperationTeam;
use App\Models\TestVessel;
use App\Models\TestVesselTest;
use App\Models\TVTestRequest;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Services\OperationsAccess;
use App\Services\ReportHistory;
use App\Services\WorkAssignmentService;
use App\Support\MultiFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WellTestingController extends Controller
{
    public function index(Request $r)
    {
        $this->authorize('viewAny', TVTestRequest::class);
        $requests = DB::table('tv_test_request_wells as w')->join('tv_test_requests as r', 'r.id', '=', 'w.tv_test_request_id')->leftJoin('oil_strings as s', 's.id', '=', 'w.oil_string_id')->leftJoin('oil_fields as f', 'f.id', '=', 'r.oil_field_id')->leftJoin('towers as t', 't.id', '=', 'r.tower_id')->leftJoin('users as u', 'u.id', '=', 'w.supervisor_id')->leftJoin('users as o', 'o.id', '=', 'w.operator_id')->whereNull('r.deleted_at')->selectRaw("w.id, w.test_vessel_test_id as report_id, r.id as request_id, s.name as well_name, f.name as field_name, t.name as tower_name, u.name as supervisor, o.name as operator, w.status, r.test_date, 'request' as source");
        $requests->whereIn('r.id', TVTestRequest::visibleToUser($r->user())->select('tv_test_requests.id'));
        $legacy = DB::table('test_vessel_tests as v')->leftJoin('oil_strings as s', 's.id', '=', 'v.oil_string_id')->leftJoin('oil_fields as f', 'f.id', '=', 'v.oil_field_id')->leftJoin('towers as t', 't.id', '=', 'v.tower_id')->leftJoin('users as o', 'o.id', '=', 'v.user_id')->whereNull('v.deleted_at')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tv_test_request_wells as w')->whereColumn('w.test_vessel_test_id', 'v.id'))->selectRaw("v.id, v.id as report_id, NULL as request_id, s.name as well_name, f.name as field_name, t.name as tower_name, NULL as supervisor, o.name as operator, v.status, v.test_date, 'report' as source");
        $legacy->whereIn('v.id', TestVesselTest::visibleTo($r->user())->select('test_vessel_tests.id'));
        $q = DB::query()->fromSub($requests->unionAll($legacy), 'tests');
        if ($r->filled('q')) {
            $term = '%'.$r->input('q').'%';
            $q->where(fn ($q) => $q->where('well_name', 'like', $term)->orWhere('field_name', 'like', $term)->orWhere('tower_name', 'like', $term)->orWhere('supervisor', 'like', $term));
        }
        if ($r->filled('status')) {
            $q->whereIn('status', MultiFilters::values($r->input('status')));
        }
        if ($r->input('tab') === 'mine') {
            $ids = TVTestRequestWell::where(fn ($q) => $q->where('supervisor_id', $r->user()->id)->orWhere('operator_id', $r->user()->id)->orWhere('assistant_id', $r->user()->id))->select('id');
            $reportIds = TestVesselTest::where('user_id', $r->user()->id)->select('id');
            $q->where(fn ($q) => $q->where(fn ($q) => $q->where('source', 'request')->whereIn('id', $ids))->orWhere(fn ($q) => $q->where('source', 'report')->whereIn('id', $reportIds)));
        }
        $tests = $q->orderByDesc('test_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('well_testing.index', compact('tests'));
    }

    public function create()
    {
        $this->authorize('create', TVTestRequest::class);
        $fields = OilField::with(['towers.oilStrings'])->orderBy('name')->get();
        $vessels = TestVessel::active()->get();
        $supervisors = User::whereHas('appointments', fn ($q) => $q->where('job', 'supervisor')->whereHas('department', fn ($q) => $q->where('code', 'WELL_TESTING')->where('is_active', true)))->orderBy('name')->get();

        return view('well_testing.create', compact('fields', 'vessels', 'supervisors'));
    }

    public function store(Request $r, OperationsAccess $access)
    {
        $this->authorize('create', TVTestRequest::class);
        $d = $r->validate(['oil_field_id' => 'required|integer', 'tower_id' => 'required|integer', 'oil_string_id' => 'required|integer', 'test_vessel_id' => ['required', Rule::exists('test_vessels', 'id')->whereNull('deleted_at')], 'supervisor_id' => 'required|exists:users,id', 'test_date' => 'required|date', 'shift' => 'required|in:morning,afternoon,night', 'notes' => 'nullable|string|max:3000']);
        $field = OilField::findOrFail($d['oil_field_id']);
        $tower = $field->towers()->findOrFail($d['tower_id']);
        $tower->oilStrings()->findOrFail($d['oil_string_id']);
        $supervisor = User::findOrFail($d['supervisor_id']);
        abort_unless($supervisor->supervises('WELL_TESTING'), 422, 'Choose a Well Testing supervisor.');
        $well = DB::transaction(function () use ($d, $r, $access) {
            $request = TVTestRequest::create(collect($d)->except(['supervisor_id', 'oil_string_id'])->all() + ['requested_by_user_id' => $r->user()->id, 'status' => 'open']);
            $well = $request->wells()->create(['oil_string_id' => $d['oil_string_id'], 'supervisor_id' => $d['supervisor_id'], 'status' => 'pending']);
            $access->audit($r->user(), 'test.created', 'well_test', $well->id, ['supervisor_id' => $d['supervisor_id']]);

            return $well;
        });

        return redirect()->route('well_testing.show', $well)->with('success', 'Test requested and assigned to its supervisor.');
    }

    public function show(TVTestRequestWell $well)
    {
        $this->authorize('view', $well->request);
        $well->load(['request.testVessel', 'oilString', 'supervisor', 'operator', 'assistant', 'testVesselTest', 'chokeSteps.readings', 'simulations']);
        $teams = OperationTeam::with('activeMembers.user')->where('supervisor_id', $well->supervisor_id)->whereHas('department', fn ($q) => $q->where('code', 'WELL_TESTING')->where('is_active', true))->get();
        $readings = $well->readings()->with('user')->orderByDesc('recorded_at')->orderByDesc('id')->paginate(30);
        $audit = DB::table('operation_audits')->where('subject_type', 'well_test')->where('subject_id', $well->id)->orderByDesc('id')->limit(100)->get();

        $certificate = EquipmentCertificate::where('test_vessel_id', $well->request->test_vessel_id)->whereDate('issued_on', '<=', $well->request->test_date)->whereDate('expires_on', '>=', $well->request->test_date)->orderByDesc('expires_on')->first();

        return view('well_testing.show', compact('well', 'teams', 'readings', 'audit', 'certificate'));
    }

    public function assign(Request $r, TVTestRequestWell $well, OperationsAccess $access)
    {
        abort_unless($r->user()->isStrictAdmin() || ($well->supervisor_id == $r->user()->id && $r->user()->supervises('WELL_TESTING')), 403);
        $d = $r->validate(['team_id' => 'nullable|exists:operation_teams,id', 'operator_id' => 'nullable|exists:users,id', 'assistant_id' => 'nullable|different:operator_id|exists:users,id', 'reason' => 'required|string|max:1000', 'supervisor_id' => 'nullable|integer|exists:users,id']);
        DB::transaction(function () use ($r, $well, $d, $access) {
            $well->request()->lockForUpdate()->firstOrFail();
            $locked = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            app(WorkAssignmentService::class)->standalone('well_test', $locked->id);
            if (! empty($d['supervisor_id']) && $d['supervisor_id'] != $locked->supervisor_id) {
                abort_unless($r->user()->isStrictAdmin(), 403);
                $new = User::findOrFail($d['supervisor_id']);
                abort_unless($new->supervises('WELL_TESTING'), 422, 'Select a Well Testing supervisor.');
                $locked->supervisor_id = $new->id;
            }
            abort_unless(in_array($locked->status, ['pending', 'in_progress', 'rejected']), 422, 'This test is under review or completed.');
            $team = isset($d['team_id']) ? OperationTeam::with('department')->findOrFail($d['team_id']) : null;
            if ($team) {
                abort_if($team->archived_at, 422, 'The team is archived.');
                abort_unless($team->supervisor_id == $locked->supervisor_id && $team->department->code === 'WELL_TESTING', 422);
            }
            foreach (['operator_id' => 'operator', 'assistant_id' => 'assistant_operator'] as $key => $job) {
                if (empty($d[$key])) {
                    continue;
                }abort_unless($team, 422, 'Select a team.');
                User::whereKey($d[$key])->lockForUpdate()->firstOrFail();
                $member = $team->activeMembers()->where('user_id', $d[$key])->where('job', $job)->first();
                if (! $member || ! in_array('record', $member->capabilities)) {
                    throw ValidationException::withMessages([$key => 'Select an active team member with Record readings permission.']);
                }
            }
            $locked->save();
            $locked->update(['team_id' => $d['team_id'] ?? null, 'operator_id' => $d['operator_id'] ?? null, 'assistant_id' => $d['assistant_id'] ?? null]);
            $access->audit($r->user(), 'test.assigned', 'well_test', $well->id, $d);
        });

        return back()->with('success', 'Execution team updated.');
    }

    public function report(Request $r, TVTestRequestWell $well, OperationsAccess $access)
    {
        $this->authorize('view', $well->request);
        abort_unless($access->execute($r->user(), $well, 'prepare_report'), 403);
        $d = $r->validate(['reading_ids' => 'required|array|min:1|max:500', 'reading_ids.*' => 'required|integer|distinct', 'notes' => 'nullable|string|max:3000']);
        DB::transaction(function () use ($well, $d, $r, $access) {
            $parent = $well->request()->lockForUpdate()->firstOrFail();
            $locked = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            abort_if(! in_array($parent->status, ['open', 'in_progress']) || ! in_array($locked->status, ['pending', 'in_progress', 'rejected']) || ($locked->test_vessel_test_id && ! in_array($locked->testVesselTest?->status, ['draft', 'rejected'])), 422, 'A final report already exists or the test is closed.');
            $rows = $locked->readings()->whereIn('id', $d['reading_ids'])->get();
            abort_unless($rows->count() === count($d['reading_ids']), 422, 'Select readings from this test only.');
            abort_if($rows->contains('excluded', true), 422, 'Excluded readings cannot be used in a report.');
            $values = [];
            foreach (['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor', 'api_gravity', 'bsw', 'gas_sg', 'water_sg'] as $key) {
                $values[$key] = $rows->avg($key);
            }
            $attributes = $values + ['user_id' => $r->user()->id, 'oil_field_id' => $parent->oil_field_id, 'tower_id' => $parent->tower_id, 'oil_string_id' => $locked->oil_string_id, 'test_vessel_id' => $parent->test_vessel_id, 'tv_test_request_well_id' => $locked->id, 'test_date' => $parent->test_date, 'shift' => $parent->shift, 'status' => 'submitted', 'notes' => $d['notes'] ?? null, 'reading_selection' => ['method' => 'arithmetic_mean', 'ids' => $rows->pluck('id')->all(), 'from' => $rows->min('recorded_at')?->toIso8601String(), 'to' => $rows->max('recorded_at')?->toIso8601String()]];
            if ($locked->test_vessel_test_id) {
                $test = $locked->testVesselTest;
                $access->audit($r->user(), 'report.revised', 'well_test', $well->id, ['previous' => $test->getAttributes()]);
                $test->update($attributes + ['reviewed_by_user_id' => null, 'reviewed_at' => null, 'review_notes' => null]);
            } else {
                $test = TestVesselTest::create($attributes);
            }
            app(ReportHistory::class)->capture($test, $r->user(), 'submitted', $d['notes'] ?? null);
            $locked->update(['test_vessel_test_id' => $test->id, 'status' => 'submitted']);
            $access->audit($r->user(), 'report.submitted', 'well_test', $well->id, ['report_id' => $test->id, 'reading_ids' => $rows->pluck('id')->all()]);
        });

        return back()->with('success', 'Final report submitted. A reviewer other than the executing author can review it.');
    }
}
