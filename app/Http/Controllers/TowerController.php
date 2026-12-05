<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTowerRequest;
use App\Http\Requests\UpdateTowerRequest;
use App\Models\OilField;
use App\Models\Tower;
use App\Services\AssetHistory;
use App\Services\DataTable\TowerDataTableService;
use App\Services\QuickOptions;
use App\Support\MultiFilters;
use Illuminate\Http\Request;

class TowerController extends Controller
{
    protected $dataTableService;

    public function __construct(TowerDataTableService $dataTableService)
    {
        $this->dataTableService = $dataTableService;
        $this->authorizeResource(Tower::class, 'tower');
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
        $assets = Tower::with('oilField')->whereHas('oilField')->withCount('oilStrings')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->input('q').'%')->orWhere('code', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('oil_field_id'), fn ($q) => $q->whereIn('oil_field_id', MultiFilters::values($request->input('oil_field_id'))))
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', MultiFilters::values($request->input('status'))))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('towers.index', compact('oilFields', 'assets'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $oilFields = OilField::orderBy('name')->get();

        return view('towers.create', compact('oilFields'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTowerRequest $request)
    {
        $tower = Tower::create($request->validated());

        if ($request->header('X-Quick-Option') === 'tower') {
            return response()->json(['option' => app(QuickOptions::class)->result($tower, 'tower')], 201);
        }

        return redirect()->route('towers.show', $tower)
            ->with('success', 'Tower created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Tower $tower)
    {
        $tower->load(['oilField', 'oilStrings' => fn ($q) => $q->withCount('mpfmTests')->withMax('mpfmTests as last_test_at', 'test_date')->orderBy('string_number')->orderBy('name')])->loadCount(['mpfmOperationalPlans', 'mpfmTests']);

        return view('towers.show', compact('tower'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tower $tower)
    {
        $oilFields = OilField::orderBy('name')->get();

        return view('towers.edit', compact('tower', 'oilFields'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTowerRequest $request, Tower $tower)
    {
        $tower->update($request->validated());

        return redirect()->route('towers.show', $tower)
            ->with('success', 'Tower updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tower $tower)
    {
        if ($tower->oilStrings()->exists() || app(AssetHistory::class)->hasHistory('tower_id', $tower->id)) {
            return back()->withErrors(['delete' => 'This site contains wells or operational history. Move its wells first, or mark it inactive.']);
        }
        $tower->delete();

        return redirect()->route('oil_fields.show', $tower->oil_field_id)
            ->with('success', 'Tower deleted successfully.');
    }
}
