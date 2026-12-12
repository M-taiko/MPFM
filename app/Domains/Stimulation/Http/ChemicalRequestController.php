<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalRequest;
use App\Domains\Stimulation\Services\ChemicalRequestService;
use App\Models\Tower;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ChemicalRequestController extends StimulationBaseController
{
    public function index(Request $r)
    {
        $r->validate(['status' => ['nullable', Rule::in(array_keys(ChemicalRequest::STATUSES))], 'site' => 'nullable|integer']);
        $requests = ChemicalRequest::with(['site', 'package', 'requester', 'lines'])
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->when($r->filled('site'), fn ($q) => $q->where('tower_id', $r->site))
            ->latest('id')->paginate(20)->withQueryString();

        return view('stimulation.requests.index', [
            'requests' => $requests, 'sites' => Tower::orderBy('name')->get(['id', 'name']),
            'canRequest' => $this->access()->can($r->user(), 'record'), 'pending' => ChemicalRequest::where('status', 'requested')->count(),
        ]);
    }

    public function create()
    {
        $this->allow('record');

        return view('stimulation.requests.form', [
            'chemicals' => Chemical::where('is_active', true)->orderBy('name')->get(),
            'sites' => Tower::with('oilField')->orderBy('name')->get(),
            'packages' => EquipmentPackage::whereHas('department', fn ($q) => $q->where('code', 'STIMULATION'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $r, ChemicalRequestService $service)
    {
        $this->allow('record');
        $d = $r->validate([
            'tower_id' => 'required|integer|exists:towers,id', 'equipment_package_id' => 'nullable|integer|exists:equipment_packages,id', 'needed_by' => 'nullable|date|after_or_equal:today', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1|max:40', 'lines.*.chemical_id' => 'nullable|integer|exists:chemicals,id', 'lines.*.quantity' => 'nullable|numeric|min:0|max:99999999',
        ]);
        $request = $service->create($r->user(), Tower::findOrFail($d['tower_id']), isset($d['equipment_package_id']) ? EquipmentPackage::findOrFail($d['equipment_package_id']) : null,
            isset($d['needed_by']) ? Carbon::parse($d['needed_by']) : null, $d['notes'] ?? null, $d['lines']);

        return redirect()->route('stimulation.requests.show', $request)->with('success', "Request {$request->request_no} sent for approval.");
    }

    public function show(ChemicalRequest $chemicalRequest)
    {
        $chemicalRequest->load(['site.oilField', 'package', 'requester', 'decider', 'lines.chemical', 'lines.receipts.lot']);
        $user = auth()->user();

        return view('stimulation.requests.show', [
            'req' => $chemicalRequest,
            'canApprove' => $this->access()->can($user, 'approve'),
            'canRecord' => $this->access()->can($user, 'record'),
            'canCancel' => $chemicalRequest->requested_by === $user->id || $this->access()->can($user, 'approve'),
        ]);
    }

    public function decision(Request $r, ChemicalRequest $chemicalRequest, ChemicalRequestService $service)
    {
        $d = $r->validate(['decision' => 'required|in:approve,reject', 'decision_note' => 'nullable|string|max:1000']);
        $service->decide($r->user(), $chemicalRequest, $d['decision'] === 'approve', $d['decision_note'] ?? null);

        return back()->with('success', $d['decision'] === 'approve' ? 'Request approved.' : 'Request rejected.');
    }

    public function cancel(Request $r, ChemicalRequest $chemicalRequest, ChemicalRequestService $service)
    {
        $service->cancel($r->user(), $chemicalRequest);

        return back()->with('success', 'Request cancelled.');
    }

    public function close(Request $r, ChemicalRequest $chemicalRequest, ChemicalRequestService $service)
    {
        $service->close($r->user(), $chemicalRequest);

        return back()->with('success', 'Request closed with what was delivered.');
    }
}
