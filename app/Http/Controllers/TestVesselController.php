<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestVesselRequest;
use App\Http\Requests\UpdateTestVesselRequest;
use App\Models\OilField;
use App\Models\TestVessel;
use App\Services\DataTable\TestVesselDataTableService;
use App\Services\QuickOptions;
use App\Support\MultiFilters;
use Illuminate\Http\Request;

class TestVesselController extends Controller
{
    protected $dataTableService;

    public function __construct(TestVesselDataTableService $dataTableService)
    {
        $this->dataTableService = $dataTableService;
        $this->authorizeResource(TestVessel::class, 'test_vessel');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->dataTableService->getDataTable($request);
        }

        $oilFields = OilField::orderBy('name')->get();
        $vessels = TestVessel::accessibleTo($request->user())->with('oilField')
            ->withCount('tests')
            ->withAvg('tests as avg_oil', 'oil_rate')
            ->withMax('tests as last_test_at', 'test_date')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->input('q').'%')->orWhere('code', 'like', '%'.$request->input('q').'%')->orWhere('serial_number', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('equipment_type'), fn ($q) => $q->whereIn('equipment_type', MultiFilters::values($request->input('equipment_type'))))
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', MultiFilters::values($request->input('status'))))
            ->when($request->filled('oil_field_id'), fn ($q) => $q->whereIn('oil_field_id', MultiFilters::values($request->input('oil_field_id'))))
            ->orderBy('name')->paginate(12)->withQueryString();
        $stats = ['total' => TestVessel::accessibleTo($request->user())->count(), 'active' => TestVessel::accessibleTo($request->user())->active()->count(), 'maintenance' => TestVessel::accessibleTo($request->user())->where('status', 'maintenance')->count(), 'types' => TestVessel::accessibleTo($request->user())->distinct()->count('equipment_type')];

        return view('test_vessels.index', compact('oilFields', 'vessels', 'stats'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $oilFields = OilField::active()->get();

        return view('test_vessels.create', compact('oilFields'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTestVesselRequest $request)
    {
        $testVessel = TestVessel::create($request->validated());

        if ($request->header('X-Quick-Option') === 'unit') {
            return response()->json(['option' => app(QuickOptions::class)->result($testVessel, 'unit')], 201);
        }

        return redirect()->route('test_vessels.index')
            ->with('success', 'Testing Unit created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(TestVessel $testVessel)
    {
        $testVessel->load('oilField')->loadCount(['tests', 'requests']);
        $tests = $testVessel->tests()->with(['user', 'oilString'])->orderByDesc('test_date')->orderByDesc('id')->paginate(15);

        return view('test_vessels.show', compact('testVessel', 'tests'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(TestVessel $testVessel)
    {
        $oilFields = OilField::active()->get();

        return view('test_vessels.edit', compact('testVessel', 'oilFields'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTestVesselRequest $request, TestVessel $testVessel)
    {
        $testVessel->update($request->validated());

        return redirect()->route('test_vessels.index')
            ->with('success', 'Testing Unit updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(TestVessel $testVessel)
    {
        if ($testVessel->tests()->withTrashed()->exists() || $testVessel->requests()->withTrashed()->exists()) {
            return back()->withErrors(['delete' => 'This unit has test or request history. Set it inactive to preserve its records.']);
        }
        $testVessel->delete();

        return redirect()->route('test_vessels.index')
            ->with('success', 'Testing Unit deleted successfully.');
    }

    /**
     * Get tests for a well testing (AJAX endpoint)
     */
    public function getTests(TestVessel $testVessel)
    {
        $this->authorize('view', $testVessel);
        $this->authorize('view', $testVessel);

        return response()->json([
            'tests' => $testVessel->tests()
                ->with('user', 'oilField', 'tower', 'oilString')
                ->latest('test_date')
                ->get(),
        ]);
    }

    /**
     * Get vessel info (oil field) for AJAX
     */
    public function getInfo(TestVessel $testVessel)
    {
        $this->authorize('view', $testVessel);

        return response()->json([
            'oil_field_id' => $testVessel->oil_field_id,
            'oil_field_name' => $testVessel->oilField?->name ?? '-',
        ]);
    }
}
