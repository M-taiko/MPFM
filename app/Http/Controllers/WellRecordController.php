<?php

namespace App\Http\Controllers;

use App\Models\MPFMTest;
use App\Models\OilString;
use App\Models\TestVesselTest;
use App\Models\WellIntegrityAnomaly;
use App\Models\WirelineOperation;
use App\Services\MPFMReview;
use App\Services\OperationsAccess;
use App\Services\ReportHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WellRecordController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function timeline(Request $r, OilString $oilString)
    {
        $user = $r->user();
        $queries = [];
        if ($user->can('viewAny', MPFMTest::class)) {
            $q = MPFMTest::where('oil_string_id', $oilString->id);
            if (! $user->can('viewAll', MPFMTest::class)) {
                $q->accessibleByOperator($user);
            }$queries[] = $q->select('id')->selectRaw("'mpfm' as kind, test_date as occurred_at, status, 'MPFM test' as label")->toBase();
        }
        if ($user->hasAnyRole(config('well_testing.viewer_roles')) || $user->departmentCan('WELL_TESTING')) {
            $q = TestVesselTest::where('oil_string_id', $oilString->id);
            if (! $user->hasAnyRole(config('well_testing.viewer_roles')) && ! $user->supervises('WELL_TESTING')) {
                $q->where(fn ($q) => $q->where('user_id', $user->id)->orWhereHas('requestWell', fn ($q) => $q->where('operator_id', $user->id)->orWhere('assistant_id', $user->id)->orWhere('supervisor_id', $user->id)));
            }
            $queries[] = $q->select('id')->selectRaw("'well_test' as kind, test_date as occurred_at, status, 'Well test report' as label")->toBase();
        }
        if ($user->canAccessWireline()) {
            $queries[] = WirelineOperation::where('oil_string_id', $oilString->id)->select('id')->selectRaw("'wireline' as kind, operation_date as occurred_at, status, operation_type as label")->toBase();
        }
        if ($user->canAccessIntegrity()) {
            $queries[] = WellIntegrityAnomaly::where('oil_string_id', $oilString->id)->select('id')->selectRaw("'integrity' as kind, created_at as occurred_at, status, category as label")->toBase();
        }
        abort_unless(count($queries), 403);
        $union = array_shift($queries);
        foreach ($queries as $q) {
            $union->unionAll($q);
        }
        $events = DB::query()->fromSub($union, 'events')->orderByDesc('occurred_at')->orderBy('kind')->orderByDesc('id')->paginate(30);

        return view('well-record.timeline', compact('oilString', 'events'));
    }

    private function report(string $kind, int $id)
    {
        abort_unless(in_array($kind, ['mpfm', 'well_test']), 404);

        return ($kind === 'mpfm' ? MPFMTest::class : TestVesselTest::class)::findOrFail($id);
    }

    public function history(Request $r, string $kind, int $id)
    {
        $report = $this->report($kind, $id);
        $this->authorize('view', $report);
        $revisions = DB::table('report_revisions')->where('report_type', $kind)->where('report_id', $id)->orderByDesc('revision')->paginate(10);

        return view('well-record.history', compact('kind', 'report', 'revisions'));
    }

    public function revise(Request $r, string $kind, int $id)
    {
        $data = $r->validate(['reason' => 'required|string|min:10|max:2000']);
        $report = $this->report($kind, $id);
        $this->authorize('view', $report);
        $code = $kind === 'mpfm' ? 'MPFM' : 'WELL_TESTING';
        abort_unless($r->user()->isStrictAdmin() || $r->user()->supervises($code), 403);
        DB::transaction(function () use ($report, $r, $data, $kind) {
            $parent = $kind === 'well_test' ? $report->requestWell?->request : null;
            if ($parent) {
                $parent->lockForUpdate()->findOrFail($parent->id);
            }
            $locked = $report->newQuery()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['approved', 'rejected']), 409, 'Only final or rejected reports can open a new revision.');
            app(ReportHistory::class)->capture($locked, $r->user(), 'revision.opened', $data['reason']);
            $locked->update($kind === 'mpfm' ? ['status' => 'draft', 'department_supervisor_id' => null, 'surveillance_supervisor_id' => null, 'approved_by_department_at' => null, 'approved_by_surveillance_at' => null] : ['status' => 'draft', 'reviewed_by_user_id' => null, 'reviewed_at' => null, 'review_notes' => null]);
            if ($kind === 'well_test' && $locked->requestWell) {
                $locked->requestWell->update(['status' => 'in_progress']);
                $locked->requestWell->request->update(['status' => 'in_progress']);
            }
            app(OperationsAccess::class)->audit($r->user(), 'report.revision_opened', $kind, $locked->id, ['reason' => $data['reason']]);
        }, 3);

        return back()->with('success', 'A new draft is open. The previous report snapshot is preserved.');
    }

    public function review(Request $r, MPFMTest $mpfmTest)
    {
        $d = $r->validate(['decision' => 'required|in:approved_by_department,approved_by_surveillance,approved,rejected', 'notes' => 'nullable|string|max:2000']);
        app(MPFMReview::class)->decide($r->user(), $mpfmTest, $d['decision'], $d['notes'] ?? null);

        return back()->with('success', 'Review recorded.');
    }
}
