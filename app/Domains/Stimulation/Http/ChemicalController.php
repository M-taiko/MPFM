<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalMovement;
use App\Domains\Stimulation\Services\ChemicalStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChemicalController extends StimulationBaseController
{
    public function index(Request $r, ChemicalStockService $stock)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|string|max:30', 'state' => 'nullable|in:low,expiring,empty,ok']);
        $chemicals = Chemical::query()
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('code', 'like', '%'.$r->q.'%')))
            ->when($r->filled('category'), fn ($q) => $q->where('category', $r->category))
            ->orderBy('name')->get();
        $totals = $stock->totals();
        $lowIds = $stock->lowStock()->pluck('chemical.id')->unique();
        $expiringIds = $stock->expiring()->pluck('chemical_id')->unique();
        $chemicals->each(function ($c) use ($totals, $lowIds, $expiringIds) {
            $c->stock = $totals[$c->id] ?? ['total' => 0, 'expired' => 0, 'usable' => 0];
            $c->low = $lowIds->contains($c->id);
            $c->expiring = $expiringIds->contains($c->id);
        });
        if ($r->filled('state')) {
            $chemicals = $chemicals->filter(fn ($c) => match ($r->state) {
                'low' => $c->low, 'expiring' => $c->expiring, 'empty' => $c->stock['usable'] <= 0, default => ! $c->low && ! $c->expiring && $c->stock['usable'] > 0,
            })->values();
        }

        return view('stimulation.chemicals.index', [
            'chemicals' => $chemicals,
            'canManage' => $this->access()->can($r->user(), 'manage_stock'),
            'canRecord' => $this->access()->can($r->user(), 'record'),
        ]);
    }

    public function create()
    {
        $this->allow('manage_stock');

        return view('stimulation.chemicals.form', ['chemical' => null]);
    }

    public function store(Request $r)
    {
        $this->allow('manage_stock');
        $chemical = Chemical::create($this->validated($r) + ['created_by' => $r->user()->id]);

        return redirect()->route('stimulation.chemicals.show', $chemical)->with('success', 'Chemical added to the catalogue.');
    }

    public function show(Chemical $chemical, ChemicalStockService $stock)
    {
        $lots = $stock->lotBalances($chemical, null, true);
        $inStock = $lots->filter(fn ($l) => $l->remaining > 0.0005)->values();
        $bySite = $inStock->groupBy('tower_id')->map(fn ($g) => ['site' => $g->first()->site, 'usable' => round($g->reject->isExpired()->sum('remaining'), 3), 'expired' => round($g->filter->isExpired()->sum('remaining'), 3)])->values();
        $onBoard = ChemicalMovement::query()->with('package')->selectRaw('equipment_package_id, sum(package_delta) as qty')
            ->where('chemical_id', $chemical->id)->whereNotNull('equipment_package_id')->groupBy('equipment_package_id')->havingRaw('sum(package_delta) > 0.0005')->get();

        return view('stimulation.chemicals.show', [
            'chemical' => $chemical, 'lots' => $inStock, 'bySite' => $bySite, 'onBoard' => $onBoard,
            'movements' => ChemicalMovement::with(['lot', 'site', 'package', 'recorder'])->where('chemical_id', $chemical->id)->latest('occurred_at')->latest('id')->paginate(15),
            'canManage' => $this->access()->can(auth()->user(), 'manage_stock'),
            'canDelete' => $this->access()->can(auth()->user(), 'administer'),
            'canRecord' => $this->access()->can(auth()->user(), 'record'),
        ]);
    }

    public function edit(Chemical $chemical)
    {
        $this->allow('manage_stock');

        return view('stimulation.chemicals.form', ['chemical' => $chemical]);
    }

    public function update(Request $r, Chemical $chemical)
    {
        $this->allow('manage_stock');
        $data = $this->validated($r, $chemical);
        if ($data['unit'] !== $chemical->unit && $chemical->movements()->exists()) {
            return back()->withInput()->withErrors(['unit' => 'The unit cannot change once stock has moved — quantities would be misread.']);
        }
        $chemical->update($data);

        return redirect()->route('stimulation.chemicals.show', $chemical)->with('success', 'Chemical updated.');
    }

    public function destroy(Chemical $chemical)
    {
        $this->allow('administer');
        if ($chemical->movements()->exists()) {
            return back()->withErrors(['chemical' => 'This chemical has stock history. Mark it inactive instead of removing it.']);
        }
        DB::transaction(fn () => $chemical->delete());

        return redirect()->route('stimulation.chemicals.index')->with('success', 'Chemical removed from the catalogue.');
    }

    private function validated(Request $r, ?Chemical $chemical = null): array
    {
        $d = $r->validate([
            'code' => ['required', 'string', 'max:60', Rule::unique('chemicals', 'code')->ignore($chemical?->id)],
            'name' => 'required|string|max:160',
            'category' => ['required', Rule::in(array_keys(Chemical::CATEGORIES))],
            'unit' => ['required', Rule::in(Chemical::UNITS)],
            'concentration' => 'nullable|string|max:80',
            'density_sg' => 'nullable|numeric|min:0|max:50',
            'hazard_class' => 'nullable|string|max:80',
            'reorder_level' => 'nullable|numeric|min:0|max:99999999',
            'storage_notes' => 'nullable|string|max:2000',
        ]);
        $d['is_active'] = $r->boolean('is_active', true);

        return $d;
    }
}
