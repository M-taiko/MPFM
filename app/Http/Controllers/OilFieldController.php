<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOilFieldRequest;
use App\Http\Requests\UpdateOilFieldRequest;
use App\Models\OilField;
use App\Models\TestVessel;
use App\Services\AssetHistory;
use App\Services\AssetOverview;
use App\Services\DataTable\OilFieldDataTableService;
use App\Services\QuickOptions;
use App\Support\MultiFilters;
use Illuminate\Http\Request;

class OilFieldController extends Controller
{
    protected $dataTableService;

    public function __construct(OilFieldDataTableService $dataTableService)
    {
        $this->dataTableService = $dataTableService;
        $this->authorizeResource(OilField::class, 'oil_field');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->dataTableService->getDataTable($request);
        }

        $fields = OilField::withCount(['towers', 'oilStrings', 'testVessels'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->input('q').'%')->orWhere('code', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('environment'), fn ($q) => MultiFilters::nullable($q, 'environment', $request->input('environment'), 'unclassified'))
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', MultiFilters::values($request->input('status'))))
            ->orderBy('name')->paginate(12)->withQueryString();

        return view('oil_fields.index', ['fields' => $fields, 'overview' => app(AssetOverview::class)->build()]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('oil_fields.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreOilFieldRequest $request)
    {
        $oilField = OilField::create($request->validated());

        if ($request->header('X-Quick-Option') === 'field') {
            return response()->json(['option' => app(QuickOptions::class)->result($oilField, 'field')], 201);
        }

        return redirect()->route('oil_fields.show', $oilField)
            ->with('success', 'Oil Field created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(OilField $oilField)
    {
        $oilField->load(['towers' => fn ($q) => $q->withCount('oilStrings')->orderBy('name'), 'testVessels'])->loadCount(['oilStrings', 'mpfmTests', 'mpfmOperationalPlans']);
        $freeVessels = TestVessel::whereNull('oil_field_id')->orderBy('name')->get();

        return view('oil_fields.show', compact('oilField', 'freeVessels'));
    }

    public function assignVessel(Request $request, OilField $oilField)
    {
        $this->authorize('update', $oilField);
        $data = $request->validate(['test_vessel_id' => 'required|integer']);
        $vessel = TestVessel::whereNull('oil_field_id')->findOrFail($data['test_vessel_id']);
        $this->authorize('update', $vessel);
        $vessel->update(['oil_field_id' => $oilField->id, 'location_id' => null]);

        return back()->with('success', 'Testing unit assigned to this field.');
    }

    public function releaseVessel(OilField $oilField, TestVessel $testVessel)
    {
        $this->authorize('update', $oilField);
        $this->authorize('update', $testVessel);
        abort_unless($testVessel->oil_field_id == $oilField->id, 404);
        $testVessel->update(['oil_field_id' => null, 'location_id' => null]);

        return back()->with('success', 'Testing unit released. Its test history is unchanged.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(OilField $oilField)
    {
        return view('oil_fields.edit', compact('oilField'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateOilFieldRequest $request, OilField $oilField)
    {
        $oilField->update($request->validated());

        return redirect()->route('oil_fields.show', $oilField)
            ->with('success', 'Oil Field updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(OilField $oilField)
    {
        if ($oilField->towers()->exists() || $oilField->testVessels()->exists() || app(AssetHistory::class)->hasHistory('oil_field_id', $oilField->id)) {
            return back()->withErrors(['delete' => 'This field contains sites, testing units or operational history. Move its assets first, or mark it inactive.']);
        }
        $oilField->delete();

        return redirect()->route('oil_fields.index')
            ->with('success', 'Oil Field deleted successfully.');
    }
}
