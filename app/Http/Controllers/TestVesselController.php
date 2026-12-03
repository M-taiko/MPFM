<?php

namespace App\Http\Controllers;

use App\Models\TestVessel;
use App\Models\OilField;
use App\Http\Requests\StoreTestVesselRequest;
use App\Http\Requests\UpdateTestVesselRequest;
use App\Services\DataTable\TestVesselDataTableService;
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
        $vessels = TestVessel::with('oilField')
            ->withCount('tests')
            ->withAvg('tests as avg_oil', 'oil_rate')
            ->withMax('tests as last_test_at', 'test_date')
            ->when($request->filled('q'),fn($q)=>$q->where(fn($q)=>$q->where('name','like','%'.$request->input('q').'%')->orWhere('code','like','%'.$request->input('q').'%')->orWhere('serial_number','like','%'.$request->input('q').'%')))
            ->when($request->filled('equipment_type'),fn($q)=>$q->where('equipment_type',$request->input('equipment_type')))
            ->when($request->filled('status'),fn($q)=>$q->where('status',$request->input('status')))
            ->when($request->filled('oil_field_id'),fn($q)=>$q->where('oil_field_id',$request->input('oil_field_id')))
            ->orderBy('name')->paginate(12)->withQueryString();
        $stats=['total'=>TestVessel::count(),'active'=>TestVessel::active()->count(),'maintenance'=>TestVessel::where('status','maintenance')->count(),'types'=>TestVessel::distinct()->count('equipment_type')];

        return view('test_vessels.index', compact('oilFields', 'vessels','stats'));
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
        TestVessel::create($request->validated());

        return redirect()->route('test_vessels.index')
            ->with('success', 'Testing Unit created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(TestVessel $testVessel)
    {
        $testVessel->load('oilField')->loadCount(['tests','requests']);
        $tests=$testVessel->tests()->with(['user','oilString'])->orderByDesc('test_date')->orderByDesc('id')->paginate(15);
        return view('test_vessels.show', compact('testVessel','tests'));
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
        if($testVessel->tests()->withTrashed()->exists() || $testVessel->requests()->withTrashed()->exists()){
            return back()->withErrors(['delete'=>'This unit has test or request history. Set it inactive to preserve its records.']);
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
        $this->authorize('view',$testVessel);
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
        return response()->json([
            'oil_field_id' => $testVessel->oil_field_id,
            'oil_field_name' => $testVessel->oilField?->name ?? '-',
        ]);
    }
}
