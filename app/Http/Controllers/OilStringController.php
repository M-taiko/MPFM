<?php

namespace App\Http\Controllers;

use App\Domains\Task\Models\Task;
use App\Http\Requests\StoreOilStringRequest;
use App\Http\Requests\UpdateOilStringRequest;
use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\PlanTask;
use App\Models\Tower;
use App\Services\AssetHistory;
use App\Services\DataTable\OilStringDataTableService;
use App\Services\QuickOptions;
use App\Support\MultiFilters;
use Illuminate\Http\Request;

class OilStringController extends Controller
{
    protected $dataTableService;

    public function __construct(OilStringDataTableService $dataTableService)
    {
        $this->dataTableService = $dataTableService;
        $this->authorizeResource(OilString::class, 'oil_string');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->dataTableService->getDataTable($request);
        }

        $towers = Tower::with('oilField')->whereHas('oilField')->orderBy('name')->get();
        $oilFields = OilField::orderBy('name')->get();
        $assets = OilString::with('tower.oilField')->whereHas('tower.oilField')->withCount('mpfmTests')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->input('q').'%')->orWhere('code', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('oil_field_id'), fn ($q) => $q->whereHas('tower', fn ($t) => $t->whereIn('oil_field_id', MultiFilters::values($request->input('oil_field_id')))))
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', MultiFilters::values($request->input('status'))))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('oil_strings.index', compact('towers', 'oilFields', 'assets'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $towers = Tower::with('oilField')->whereHas('oilField')->orderBy('name')->get();

        return view('oil_strings.create', compact('towers'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreOilStringRequest $request)
    {
        $oilString = OilString::create($request->validated());

        if ($request->header('X-Quick-Option') === 'well') {
            return response()->json(['option' => app(QuickOptions::class)->result($oilString, 'well')], 201);
        }

        return redirect()->route('towers.show', $oilString->tower_id)
            ->with('success', 'Oil String created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(OilString $oilString)
    {
        $oilString->load('tower.oilField');
        $actor = auth()->user();
        $canMpfm = $actor->can('viewAny', MPFMTest::class);
        $query = $oilString->mpfmTests()->when(! $canMpfm, fn ($q) => $q->whereRaw('0=1'));
        if ($canMpfm && ! $actor->can('viewAll', MPFMTest::class)) {
            $query->accessibleByOperator($actor);
        }
        $approved = (clone $query)->where('status', 'approved');
        $aggregate = (clone $approved)->selectRaw('COUNT(*) as approved_count, AVG(oil_rate) as avg_oil_rate, MAX(oil_rate) as max_oil_rate, AVG(gas_rate) as avg_gas_rate, AVG(water_cut) as avg_water_cut, AVG(gor) as avg_gor, AVG(pressure) as avg_pressure, AVG(temperature) as avg_temperature')->first();
        $columns = ['id', 'user_id', 'oil_string_id', 'test_date', 'shift', 'status', 'oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor'];
        $latest = (clone $approved)->orderByDesc('test_date')->orderByDesc('id')->first($columns);
        $stats = $aggregate->getAttributes() + ['total_tests' => (clone $query)->count(), 'latest_oil_rate' => $latest?->oil_rate, 'latest_test_date' => $latest?->test_date];
        $mpfmTests = (clone $query)->with('user:id,name')->orderByDesc('test_date')->orderByDesc('id')->paginate(25, $columns)->withQueryString();
        $chartTests = (clone $approved)->orderByDesc('test_date')->orderByDesc('id')->limit(180)->get($columns)->reverse()->values();
        $office = $actor->isStrictAdmin() || $actor->hasRole(['job_officer', 'surveillance_supervisor', 'hq_supervisor']);
        $deptIds = $actor->appointments()->where('job', 'supervisor')->pluck('department_id');
        $tasks = Task::where('oil_string_id', $oilString->id)->when(! $office, fn ($q) => $q->where(fn ($q) => $q->where('assigned_to_user_id', $actor->id)->orWhere('created_by_user_id', $actor->id)->orWhereIn('department_id', $deptIds)->orWhereHas('operators', fn ($q) => $q->where('users.id', $actor->id))))->with('department:id,name')->latest()->limit(30)->get();
        $planTasks = PlanTask::where('oil_string_id', $oilString->id)->when(! $office, fn ($q) => $q->where(fn ($q) => $q->where('assigned_operator_id', $actor->id)->orWhereIn('department_id', $deptIds)))->with('department:id,name')->orderByDesc('scheduled_date')->limit(30)->get();
        $profile = request()->validate(['source_units' => 'nullable|in:field,metric,metric_k'])['source_units'] ?? 'field';
        $units = ['oil' => $profile === 'field' ? 'B/D' : 'm³/d', 'gas' => ['field' => 'MMscf/d', 'metric' => 'm³/d', 'metric_k' => '10³ m³/d'][$profile], 'pressure' => $profile === 'field' ? 'psia' : 'bara', 'temperature' => $profile === 'field' ? '°F' : '°C', 'gor' => $profile === 'field' ? 'scf/STB' : 'm³/m³'];

        return view('oil_strings.show', compact('oilString', 'canMpfm', 'mpfmTests', 'stats', 'chartTests', 'tasks', 'planTasks', 'units', 'profile'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(OilString $oilString)
    {
        $towers = Tower::with('oilField')->whereHas('oilField')->orderBy('name')->get();

        return view('oil_strings.edit', compact('oilString', 'towers'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateOilStringRequest $request, OilString $oilString)
    {
        $oilString->update($request->validated());

        return redirect()->route('oil_strings.show', $oilString)
            ->with('success', 'Oil String updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(OilString $oilString)
    {
        if (app(AssetHistory::class)->wellHasHistory($oilString)) {
            return back()->withErrors(['delete' => 'This well has tests, tasks or integrity records. Mark it inactive to preserve its history.']);
        }
        $oilString->delete();

        return redirect()->route('towers.show', $oilString->tower_id)
            ->with('success', 'Oil String deleted successfully.');
    }
}
