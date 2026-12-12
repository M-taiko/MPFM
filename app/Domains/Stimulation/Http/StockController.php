<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalLot;
use App\Domains\Stimulation\Models\ChemicalMovement;
use App\Domains\Stimulation\Models\ChemicalRequestLine;
use App\Domains\Stimulation\Services\ChemicalStockService;
use App\Models\Tower;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StockController extends StimulationBaseController
{
    private const TYPES = ['receipt', 'load', 'return', 'adjustment'];

    public function index(Request $r)
    {
        $r->validate(['chemical' => 'nullable|integer', 'site' => 'nullable|integer', 'package' => 'nullable|integer', 'type' => ['nullable', Rule::in(array_keys(ChemicalMovement::TYPES))], 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $movements = ChemicalMovement::with(['chemical', 'lot', 'site', 'package', 'recorder'])
            ->when($r->filled('chemical'), fn ($q) => $q->where('chemical_id', $r->chemical))
            ->when($r->filled('site'), fn ($q) => $q->where('tower_id', $r->site))
            ->when($r->filled('package'), fn ($q) => $q->where('equipment_package_id', $r->package))
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->when($r->filled('from'), fn ($q) => $q->whereDate('occurred_at', '>=', $r->from))
            ->when($r->filled('to'), fn ($q) => $q->whereDate('occurred_at', '<=', $r->to))
            ->latest('occurred_at')->latest('id')->paginate(25)->withQueryString();

        return view('stimulation.stock.index', [
            'movements' => $movements,
            'chemicals' => Chemical::orderBy('name')->get(['id', 'name', 'unit']),
            'sites' => Tower::orderBy('name')->get(['id', 'name']),
            'packages' => $this->packages(),
            'canRecord' => $this->access()->can($r->user(), 'record'),
            'canAdjust' => $this->access()->can($r->user(), 'manage_stock'),
        ]);
    }

    public function create(Request $r, ChemicalStockService $stock)
    {
        $type = $r->query('type', 'receipt');
        abort_unless(in_array($type, self::TYPES, true), 404);
        $this->allow($type === 'adjustment' ? 'manage_stock' : 'record');

        $line = $r->filled('request_line') ? ChemicalRequestLine::with(['request', 'chemical'])->find($r->integer('request_line')) : null;

        return view('stimulation.stock.form', [
            'type' => $type,
            'chemicals' => Chemical::where('is_active', true)->orderBy('name')->get(),
            'sites' => Tower::with('oilField')->orderBy('name')->get(),
            'packages' => $this->packages(),
            'lots' => in_array($type, ['adjustment', 'load'], true) ? $stock->lotBalances() : collect(),
            'availability' => $stock->lotBalances()->reject->isExpired()->groupBy('chemical_id')->map(fn ($g) => $g->groupBy('tower_id')->map(fn ($x) => round($x->sum('remaining'), 3))),
            'onboard' => $this->packages()->mapWithKeys(fn ($p) => [$p->id => $stock->onBoard($p)->groupBy('chemical_id')->map(fn ($x) => round($x->sum('onboard'), 3))]),
            'lines' => $type === 'receipt' ? $this->receivableLines() : collect(),
            'line' => $line,
            'preset' => $r->only(['chemical', 'site', 'package']),
        ]);
    }

    public function store(Request $r, ChemicalStockService $stock)
    {
        $type = $r->validate(['type' => ['required', Rule::in(self::TYPES)]])['type'];
        $this->allow($type === 'adjustment' ? 'manage_stock' : 'record');
        // The form sends Dubai local time; "not in the future" must be judged in that zone, not the server's.
        $common = [
            'occurred_at' => ['required', 'date', function ($attribute, $value, $fail) {
                if (Carbon::parse($value, 'Asia/Dubai')->gt(now()->addMinutes(2))) {
                    $fail('The movement time cannot be in the future.');
                }
            }],
            'notes' => 'nullable|string|max:2000',
        ];
        $when = fn ($d) => Carbon::parse($d['occurred_at'], 'Asia/Dubai')->utc();
        $user = $r->user();

        if ($type === 'receipt') {
            $d = $r->validate($common + [
                'chemical_id' => 'required|integer|exists:chemicals,id', 'tower_id' => 'required|integer|exists:towers,id', 'quantity' => 'required|numeric|gt:0|max:99999999',
                'batch_no' => 'nullable|string|max:80', 'expires_on' => 'nullable|date', 'reference_no' => 'nullable|string|max:80', 'source_warehouse' => 'nullable|string|max:120',
                'chemical_request_line_id' => 'nullable|integer|exists:chemical_request_lines,id',
            ]);
            $stock->receive($user, Chemical::findOrFail($d['chemical_id']), Tower::findOrFail($d['tower_id']), (float) $d['quantity'], $d['batch_no'] ?? null,
                isset($d['expires_on']) ? Carbon::parse($d['expires_on']) : null, $when($d), $d['reference_no'] ?? null, $d['source_warehouse'] ?? null,
                isset($d['chemical_request_line_id']) ? ChemicalRequestLine::with('request')->find($d['chemical_request_line_id']) : null, $d['notes'] ?? null);
            $msg = 'Receipt recorded.';
        } elseif ($type === 'load') {
            $d = $r->validate($common + ['chemical_id' => 'required|integer|exists:chemicals,id', 'tower_id' => 'required|integer|exists:towers,id', 'equipment_package_id' => 'required|integer|exists:equipment_packages,id', 'quantity' => 'required|numeric|gt:0|max:99999999', 'chemical_lot_id' => 'nullable|integer|exists:chemical_lots,id']);
            $moves = $stock->load($user, Chemical::findOrFail($d['chemical_id']), Tower::findOrFail($d['tower_id']), EquipmentPackage::findOrFail($d['equipment_package_id']), (float) $d['quantity'], $when($d), $d['notes'] ?? null,
                isset($d['chemical_lot_id']) ? ChemicalLot::findOrFail($d['chemical_lot_id']) : null);
            $msg = 'Loaded onto the package'.($moves->count() > 1 ? " from {$moves->count()} batches (oldest expiry first)." : '.');
        } elseif ($type === 'return') {
            $d = $r->validate($common + ['chemical_id' => 'required|integer|exists:chemicals,id', 'equipment_package_id' => 'required|integer|exists:equipment_packages,id', 'quantity' => 'required|numeric|gt:0|max:99999999']);
            $stock->returnToSite($user, Chemical::findOrFail($d['chemical_id']), EquipmentPackage::findOrFail($d['equipment_package_id']), (float) $d['quantity'], $when($d), $d['notes'] ?? null);
            $msg = 'Returned to site stock.';
        } else {
            $d = $r->validate($common + ['chemical_lot_id' => 'required|integer|exists:chemical_lots,id', 'quantity' => 'required|numeric|max:99999999', 'notes' => 'required|string|max:2000']);
            $stock->adjust($user, ChemicalLot::findOrFail($d['chemical_lot_id']), (float) $d['quantity'], $d['notes'], $when($d));
            $msg = 'Stock adjusted.';
        }

        return redirect()->route('stimulation.stock.index')->with('success', $msg);
    }

    private function packages()
    {
        return EquipmentPackage::whereHas('department', fn ($q) => $q->where('code', 'STIMULATION'))->orderBy('name')->get(['id', 'name', 'code']);
    }

    private function receivableLines()
    {
        return ChemicalRequestLine::with(['request.site', 'chemical'])->whereHas('request', fn ($q) => $q->whereIn('status', ['approved', 'partially_received']))->get()
            ->each(fn ($l) => $l->outstanding = max(0, round($l->quantity - $l->receivedQuantity(), 3)))->filter(fn ($l) => $l->outstanding > 0)->values();
    }
}
