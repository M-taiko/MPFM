<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Stimulation\Models\StimulationEquipment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EquipmentController extends StimulationBaseController
{
    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'type' => 'nullable|string|max:30', 'status' => 'nullable|string|max:20', 'cert' => 'nullable|in:valid,expiring,expired,none']);
        $items = StimulationEquipment::query()
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('code', 'like', '%'.$r->q.'%')->orWhere('serial_number', 'like', '%'.$r->q.'%')->orWhere('manufacturer', 'like', '%'.$r->q.'%')))
            ->when($r->filled('type'), fn ($q) => $q->where('equipment_type', $r->type))
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->orderBy('name')->get();
        if ($r->filled('cert')) {
            $items = $items->filter(fn ($e) => $e->certState() === $r->cert)->values();
        }
        $page = $this->paginateCollection($items, 15, $r);
        $currentPackages = \App\Domains\Stimulation\Models\PackageStimulationEquipment::active()->whereIn('stimulation_equipment_id', $page->pluck('id'))->with('package')->get()->keyBy('stimulation_equipment_id');

        return view('stimulation.equipment.index', [
            'items' => $page,
            'currentPackages' => $currentPackages,
            'canManage' => $this->access()->can($r->user(), 'manage_equipment'),
        ]);
    }

    public function create()
    {
        $this->allow('manage_equipment');

        return view('stimulation.equipment.form', ['equipment' => null]);
    }

    public function store(Request $r)
    {
        $this->allow('manage_equipment');
        $data = $this->validated($r);
        $equipment = StimulationEquipment::create($data + ['created_by' => $r->user()->id]);

        return redirect()->route('stimulation.equipment.show', $equipment)->with('success', 'Equipment registered.');
    }

    public function show(StimulationEquipment $equipment)
    {
        $equipment->load(['periods' => fn ($q) => $q->with('package')->latest('starts_at')]);

        return view('stimulation.equipment.show', [
            'equipment' => $equipment,
            'current' => $equipment->periods->first(fn ($p) => $p->starts_at->lte(now()) && (! $p->ends_at || $p->ends_at->gt(now()))),
            'canManage' => $this->access()->can(auth()->user(), 'manage_equipment'),
            'canDelete' => $this->access()->can(auth()->user(), 'administer'),
        ]);
    }

    public function edit(StimulationEquipment $equipment)
    {
        $this->allow('manage_equipment');

        return view('stimulation.equipment.form', ['equipment' => $equipment]);
    }

    public function update(Request $r, StimulationEquipment $equipment)
    {
        $this->allow('manage_equipment');
        $equipment->update($this->validated($r, $equipment));

        return redirect()->route('stimulation.equipment.show', $equipment)->with('success', 'Equipment updated.');
    }

    public function destroy(StimulationEquipment $equipment)
    {
        $this->allow('administer');
        if ($equipment->currentPeriod()) {
            return back()->withErrors(['equipment' => 'Release this equipment from its package before removing it.']);
        }
        $equipment->delete();

        return redirect()->route('stimulation.equipment.index')->with('success', 'Equipment removed. Its allocation history is kept.');
    }

    private function validated(Request $r, ?StimulationEquipment $equipment = null): array
    {
        $d = $r->validate([
            'code' => ['required', 'string', 'max:60', Rule::unique('stimulation_equipment', 'code')->ignore($equipment?->id)],
            'name' => 'required|string|max:160',
            'equipment_type' => ['required', Rule::in(array_keys(StimulationEquipment::TYPES))],
            'manufacturer' => 'nullable|string|max:120',
            'equipment_model' => 'nullable|string|max:120',
            'serial_number' => 'nullable|string|max:120',
            'capacity' => 'nullable|numeric|min:0|max:9999999999',
            'capacity_unit' => ['nullable', Rule::in(StimulationEquipment::CAPACITY_UNITS)],
            'max_pressure_psi' => 'nullable|integer|min:0|max:200000',
            'max_rate_bpm' => 'nullable|numeric|min:0|max:9999',
            'rated_hhp' => 'nullable|integer|min:0|max:100000',
            'year_built' => 'nullable|integer|min:1950|max:'.((int) date('Y') + 1),
            'status' => ['required', Rule::in(array_keys(StimulationEquipment::STATUSES))],
            'certificate_no' => 'nullable|string|max:80',
            'certificate_expires_on' => 'nullable|date',
            'last_inspection_on' => 'nullable|date',
            'next_inspection_on' => 'nullable|date',
            'spec_keys' => 'nullable|array|max:20',
            'spec_keys.*' => 'nullable|string|max:60',
            'spec_values' => 'nullable|array|max:20',
            'spec_values.*' => 'nullable|string|max:160',
            'notes' => 'nullable|string|max:3000',
        ]);
        $specs = [];
        foreach (($d['spec_keys'] ?? []) as $i => $key) {
            $key = trim((string) $key);
            if ($key !== '') {
                $specs[$key] = trim((string) ($d['spec_values'][$i] ?? ''));
            }
        }
        unset($d['spec_keys'], $d['spec_values']);
        $d['specs'] = $specs ?: null;

        return $d;
    }

    private function paginateCollection($items, int $perPage, Request $r)
    {
        $page = max(1, (int) $r->input('page', 1));

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(), $items->count(), $perPage, $page,
            ['path' => $r->url(), 'query' => $r->query()]
        );
    }
}
