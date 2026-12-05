<?php

namespace App\Http\Controllers;

use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\Tower;
use App\Models\User;
use App\Services\ReportingService;
use App\Support\MultiFilters;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    protected $reportingService;

    public function __construct(ReportingService $reportingService)
    {
        $this->reportingService = $reportingService;
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', MPFMTest::class);
        $filters = $request->validate(['start_date' => 'nullable|date', 'end_date' => 'nullable|date'.($request->filled('start_date') ? '|after_or_equal:start_date' : ''), 'oil_field_id' => ['nullable', MultiFilters::rule()], 'tower_id' => 'nullable|integer', 'user_id' => 'nullable|integer', 'status' => ['nullable', MultiFilters::rule(['draft', 'submitted', 'approved', 'rejected'])], 'date' => 'nullable|date', 'shift' => 'nullable|in:morning,afternoon,night']);
        $query = MPFMTest::with(['user', 'oilField', 'tower', 'oilString']);
        if (! $request->user()->can('viewAll', MPFMTest::class)) {
            $query->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhereHas('mpfmOperationalPlan', fn ($p) => $p->where('assigned_user_id', $request->user()->id)));
        }
        foreach (['oil_field_id', 'tower_id', 'user_id', 'status', 'shift'] as $key) {
            if (! empty($filters[$key])) {
                $query->whereIn($key, MultiFilters::values($filters[$key]));
            }
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('test_date', '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('test_date', '<=', $filters['end_date']);
        }
        if (! empty($filters['date'])) {
            $query->whereDate('test_date', $filters['date']);
        }
        $summary = ['Tests' => (clone $query)->count(), 'Approved' => (clone $query)->where('status', 'approved')->count(), 'Awaiting review' => (clone $query)->where('status', 'submitted')->count()];
        $tests = $query->orderByDesc('test_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $fields = OilField::orderBy('name')->get(['id', 'name']);
        $title = ucwords(str_replace(['reports.', '_'], ['', ' '], $request->route()->getName()));
        if ($title === 'Index') {
            $title = 'MPFM reports';
        }

        return view('reports.workspace', compact('tests', 'summary', 'fields', 'title'));
    }

    /**
     * Operator Performance Report
     */
    public function operatorPerformance(Request $request)
    {
        if (! $request->ajax()) {
            return $this->index($request);
        }
        $this->authorize('viewAll', MPFMTest::class);
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $userId = $request->input('user_id');

        $report = $this->reportingService->getOperatorPerformanceReport($startDate, $endDate, $userId);

        if ($request->ajax()) {
            return response()->json($report);
        }

        $users = User::role('mpfm_operator')->get();

        return view('reports.operator_performance', compact('report', 'users'));
    }

    /**
     * MPFM Tests Count Report
     */
    public function mpfmTestsCount(Request $request)
    {
        if (! $request->ajax()) {
            return $this->index($request);
        }
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $groupBy = $request->input('group_by', 'date');

        $report = $this->reportingService->getMPFMTestsCountReport($startDate, $endDate, $groupBy);

        if ($request->ajax()) {
            return response()->json($report);
        }

        return view('reports.mpfm_tests_count', compact('report'));
    }

    /**
     * Tower Efficiency Report
     */
    public function towerEfficiency(Request $request)
    {
        if (! $request->ajax()) {
            return $this->index($request);
        }
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $towerId = $request->input('tower_id');

        $report = $this->reportingService->getTowerEfficiencyReport($startDate, $endDate, $towerId);

        if ($request->ajax()) {
            return response()->json($report);
        }

        $towers = Tower::active()->get();

        return view('reports.tower_efficiency', compact('report', 'towers'));
    }

    /**
     * Field Production Summary Report
     */
    public function fieldProductionSummary(Request $request)
    {
        if (! $request->ajax()) {
            return $this->index($request);
        }
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $oilFieldId = $request->input('oil_field_id');

        $report = $this->reportingService->getFieldProductionSummaryReport($startDate, $endDate, $oilFieldId);

        if ($request->ajax()) {
            return response()->json($report);
        }

        $oilFields = OilField::active()->get();

        return view('reports.field_production_summary', compact('report', 'oilFields'));
    }

    /**
     * Date and Shift Report
     */
    public function dateShift(Request $request)
    {
        if (! $request->ajax()) {
            return $this->index($request);
        }
        $date = $request->input('date', now()->format('Y-m-d'));
        $shift = $request->input('shift');

        $report = $this->reportingService->getDateShiftReport($date, $shift);

        if ($request->ajax()) {
            return response()->json($report);
        }

        return view('reports.date_shift', compact('report'));
    }
}
