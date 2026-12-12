<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\StimulationOperation as Op;
use App\Domains\Stimulation\Models\StimulationReading;
use App\Domains\Stimulation\Models\StimulationStage;
use App\Domains\Stimulation\Services\ChemicalStockService;
use App\Domains\Stimulation\Services\OperationAnalysis;
use App\Domains\Stimulation\Services\OperationWorkflow;
use App\Domains\Stimulation\Services\PumpingData;
use App\Domains\Stimulation\Services\WellTestRates;
use App\Models\OilString;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class OperationController extends StimulationBaseController
{
    public function index(Request $r)
    {
        $r->validate(['status' => ['nullable', Rule::in(array_keys(Op::STATUSES))], 'type' => ['nullable', Rule::in(array_keys(Op::TYPES))], 'package' => 'nullable|integer', 'well' => 'nullable|integer', 'q' => 'nullable|string|max:60']);
        $ops = Op::with(['well.tower', 'package'])
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->when($r->filled('type'), fn ($q) => $q->where('operation_type', $r->type))
            ->when($r->filled('package'), fn ($q) => $q->where('equipment_package_id', $r->package))
            ->when($r->filled('well'), fn ($q) => $q->where('oil_string_id', $r->well))
            ->when($r->filled('q'), fn ($q) => $q->where('operation_no', 'like', '%'.$r->q.'%'))
            ->orderByRaw("case status when 'in_progress' then 0 when 'completed' then 1 when 'planned' then 2 else 3 end")->latest('id')->paginate(15)->withQueryString();

        return view('stimulation.operations.index', [
            'ops' => $ops, 'packages' => $this->packages(), 'wells' => OilString::orderBy('name')->get(['id', 'name']),
            'canOperate' => $this->access()->can($r->user(), 'operate'),
            'awaiting' => Op::where('status', 'completed')->count(),
        ]);
    }

    public function create(Request $r)
    {
        $this->allow('operate');

        return view('stimulation.operations.form', $this->formData(null) + ['preset' => $r->only(['well', 'package', 'type'])]);
    }

    public function store(Request $r, OperationWorkflow $workflow)
    {
        $this->allow('operate');
        $data = $this->validated($r);
        $op = $workflow->create($r->user(), $data, $r->input('stages', []), $r->boolean('start_now'));

        return redirect()->route('stimulation.operations.show', $op)->with('success', $op->isRunning() ? "{$op->operation_no} started — record the pumping data as it happens." : "{$op->operation_no} planned.");
    }

    public function show(Op $operation, OperationAnalysis $analysis, ChemicalStockService $stock, WellTestRates $rates)
    {
        $operation->load(['well.tower.oilField', 'package', 'stages.chemical', 'creator', 'starter', 'completer', 'approver']);
        $user = auth()->user();
        $a = $this->access();
        $tests = $rates->forWell($operation->well);
        $startDay = ($operation->started_at ?? now())->copy()->startOfDay();
        $endDay = ($operation->ended_at ?? $operation->started_at ?? now())->copy()->startOfDay();

        return view('stimulation.operations.show', [
            'op' => $operation,
            'stats' => $analysis->stats($operation),
            'chart' => $analysis->chart($operation),
            'readings' => $operation->readings()->reorder()->with(['stage', 'recorder'])->latest('recorded_at')->latest('id')->limit(40)->get(),
            'consumed' => $operation->consumptions()->with(['chemical', 'lot'])->latest('id')->get(),
            'onBoard' => $stock->onBoard($operation->package),
            'chemicals' => Chemical::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'preTests' => $tests->filter(fn ($t) => $t['date']->lte($startDay->copy()->endOfDay()))->values(),
            'postTests' => $tests->filter(fn ($t) => $t['date']->gte($endDay))->values(),
            'canOperate' => $a->can($user, 'operate', $operation->package),
            'canRecord' => $a->can($user, 'record', $operation->package),
            'canApprove' => $a->can($user, 'approve', $operation->package),
        ]);
    }

    public function edit(Op $operation)
    {
        abort_unless(in_array($operation->status, ['planned', 'in_progress'], true), 404);
        $this->allow('operate', $operation->package);

        return view('stimulation.operations.form', $this->formData($operation->load('stages')) + ['preset' => []]);
    }

    public function update(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $workflow->update($r->user(), $operation, $this->validated($r), $r->input('stages', []));

        return redirect()->route('stimulation.operations.show', $operation)->with('success', 'Job plan updated.');
    }

    public function addStage(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'stage_type' => ['required', Rule::in(array_keys(Op::STAGE_TYPES))], 'fluid' => 'nullable|string|max:160', 'chemical_id' => 'nullable|integer|exists:chemicals,id',
            'planned_volume_bbl' => 'nullable|numeric|min:0|max:9999999', 'planned_rate_bpm' => 'nullable|numeric|min:0|max:500', 'planned_max_pressure_psi' => 'nullable|integer|min:0|max:40000', 'notes' => 'nullable|string|max:500',
        ]);
        $stage = $workflow->addStage($r->user(), $operation, $d);

        return redirect()->to(route('stimulation.operations.show', $operation).'#stages')->with('success', "Stage \"{$stage->name}\" added.");
    }

    public function updateStage(Request $r, Op $operation, StimulationStage $stage, OperationWorkflow $workflow)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'stage_type' => ['required', Rule::in(array_keys(Op::STAGE_TYPES))], 'fluid' => 'nullable|string|max:160', 'chemical_id' => 'nullable|integer|exists:chemicals,id',
            'planned_volume_bbl' => 'nullable|numeric|min:0|max:9999999', 'planned_rate_bpm' => 'nullable|numeric|min:0|max:500', 'planned_max_pressure_psi' => 'nullable|integer|min:0|max:40000', 'notes' => 'nullable|string|max:500',
        ]);
        $workflow->updateStage($r->user(), $operation, $stage, $d);

        return redirect()->to(route('stimulation.operations.show', $operation).'#stages')->with('success', 'Stage updated.');
    }

    public function updateReading(Request $r, Op $operation, StimulationReading $reading, PumpingData $data)
    {
        $d = $r->validate(['recorded_at' => 'required|date', 'treating_pressure_psi' => 'required|numeric|min:0', 'rate_bpm' => 'required|numeric|min:0',
            'cumulative_volume_bbl' => 'nullable|numeric|min:0', 'annulus_pressure_psi' => 'nullable|numeric|min:0', 'bhp_psi' => 'nullable|numeric|min:0', 'stimulation_stage_id' => 'nullable|integer']);
        $data->update($r->user(), $operation, $reading, $d);

        return back()->with('success', 'Reading updated.');
    }

    public function removeStage(Request $r, Op $operation, StimulationStage $stage, OperationWorkflow $workflow)
    {
        $workflow->removeStage($r->user(), $operation, $stage);

        return redirect()->to(route('stimulation.operations.show', $operation).'#stages')->with('success', 'Stage removed.');
    }

    public function start(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate(['started_at' => 'nullable|date']);
        $workflow->start($r->user(), $operation, isset($d['started_at']) ? Carbon::parse($d['started_at'], 'Asia/Dubai')->utc() : now());

        return back()->with('success', 'Job started. Record the pumping data as it happens.');
    }

    public function complete(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate(['summary' => 'nullable|string|max:4000']);
        $workflow->complete($r->user(), $operation, $d['summary'] ?? null);

        return back()->with('success', 'Job completed and sent to the supervisor for approval.');
    }

    public function approve(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate(['decision' => 'required|in:approve,return', 'note' => 'nullable|string|max:2000']);
        if ($d['decision'] === 'approve') {
            $workflow->approve($r->user(), $operation, $d['note'] ?? null);

            return back()->with('success', 'Job approved.');
        }
        $workflow->sendBack($r->user(), $operation, (string) ($d['note'] ?? ''));

        return back()->with('success', 'Job sent back to the operator for correction.');
    }

    public function reopen(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate(['return_note' => 'required|string|max:2000']);
        $workflow->reopen($r->user(), $operation, $d['return_note']);

        return back()->with('success', 'Job reopened — the operator can correct it and complete it again.');
    }

    public function cancel(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate(['cancel_reason' => 'required|string|max:1000']);
        $workflow->cancel($r->user(), $operation, $d['cancel_reason']);

        return redirect()->route('stimulation.operations.index')->with('success', 'Job cancelled.');
    }

    public function evaluate(Request $r, Op $operation, OperationWorkflow $workflow)
    {
        $d = $r->validate([
            'pre_ref' => ['nullable', 'regex:/^(tv|mp):\d+$/'], 'post_ref' => ['nullable', 'regex:/^(tv|mp):\d+$/'],
            'pre_oil_rate' => 'nullable|numeric|min:0|max:9999999', 'pre_gas_rate' => 'nullable|numeric|min:0|max:9999999', 'pre_water_cut' => 'nullable|numeric|between:0,100',
            'post_oil_rate' => 'nullable|numeric|min:0|max:9999999', 'post_gas_rate' => 'nullable|numeric|min:0|max:9999999', 'post_water_cut' => 'nullable|numeric|between:0,100',
            'skin_before' => 'nullable|numeric|between:-10,500', 'skin_after' => 'nullable|numeric|between:-10,500', 'pi_before' => 'nullable|numeric|min:0|max:99999', 'pi_after' => 'nullable|numeric|min:0|max:99999',
            'outcome' => ['nullable', Rule::in(array_keys(Op::OUTCOMES))], 'evaluation_notes' => 'nullable|string|max:4000',
        ]);
        $workflow->evaluate($r->user(), $operation, $d);

        return back()->with('success', 'Evaluation saved.');
    }

    public function storeReading(Request $r, Op $operation, PumpingData $data)
    {
        $d = $r->validate(['recorded_at' => 'required|date', 'treating_pressure_psi' => 'required|numeric|min:0', 'rate_bpm' => 'required|numeric|min:0',
            'cumulative_volume_bbl' => 'nullable|numeric|min:0', 'annulus_pressure_psi' => 'nullable|numeric|min:0', 'bhp_psi' => 'nullable|numeric|min:0', 'stimulation_stage_id' => 'nullable|integer']);
        $data->add($r->user(), $operation, $d);

        return back()->with('success', 'Reading recorded.');
    }

    public function importReadings(Request $r, Op $operation, PumpingData $data)
    {
        $d = $r->validate(['paste' => 'required|string|max:60000', 'stimulation_stage_id' => 'nullable|integer']);
        $n = $data->import($r->user(), $operation, $d['paste'], $d['stimulation_stage_id'] ?? null);

        return back()->with('success', "{$n} readings recorded.");
    }

    public function destroyReading(Request $r, Op $operation, StimulationReading $reading, PumpingData $data)
    {
        $data->delete($r->user(), $operation, $reading);

        return back()->with('success', 'Reading removed.');
    }

    public function consume(Request $r, Op $operation, ChemicalStockService $stock)
    {
        $d = $r->validate(['chemical_id' => 'required|integer|exists:chemicals,id', 'quantity' => 'required|numeric|gt:0|max:99999999', 'notes' => 'nullable|string|max:500']);
        $moves = $stock->consume($r->user(), $operation, Chemical::findOrFail($d['chemical_id']), (float) $d['quantity'], now(), $d['notes'] ?? null);

        return back()->with('success', 'Chemical use recorded'.($moves->count() > 1 ? " (from {$moves->count()} batches)." : '.'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function packages()
    {
        return EquipmentPackage::whereHas('department', fn ($q) => $q->where('code', 'STIMULATION'))->orderBy('name')->get(['id', 'name', 'code', 'status']);
    }

    private function formData(?Op $op): array
    {
        return [
            'op' => $op,
            'wells' => OilString::with('tower.oilField')->orderBy('name')->get(),
            'packages' => $this->packages(),
            'chemicals' => Chemical::where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit']),
        ];
    }

    private function validated(Request $r): array
    {
        $r->validate([
            'stages' => 'required|array|min:1|max:30', 'stages.*.id' => 'nullable|integer', 'stages.*.name' => 'nullable|string|max:120',
            'stages.*.stage_type' => ['nullable', Rule::in(array_keys(Op::STAGE_TYPES))], 'stages.*.fluid' => 'nullable|string|max:160', 'stages.*.chemical_id' => 'nullable|integer|exists:chemicals,id',
            'stages.*.planned_volume_bbl' => 'nullable|numeric|min:0|max:9999999', 'stages.*.planned_rate_bpm' => 'nullable|numeric|min:0|max:500', 'stages.*.planned_max_pressure_psi' => 'nullable|integer|min:0|max:40000',
            'stages.*.notes' => 'nullable|string|max:500',
        ]);

        return $r->validate([
            'operation_type' => ['required', Rule::in(array_keys(Op::TYPES))], 'oil_string_id' => 'required|integer|exists:oil_strings,id', 'equipment_package_id' => 'required|integer|exists:equipment_packages,id',
            'objective' => 'nullable|string|max:2000', 'formation' => 'nullable|string|max:120',
            'interval_top_m' => 'nullable|numeric|min:0|max:30000', 'interval_bottom_m' => 'nullable|numeric|min:0|max:30000',
            'max_treating_pressure_psi' => 'nullable|integer|min:0|max:40000', 'design_rate_bpm' => 'nullable|numeric|min:0|max:500', 'displacement_volume_bbl' => 'nullable|numeric|min:0|max:999999',
            'planned_date' => 'nullable|date',
        ]);
    }
}
