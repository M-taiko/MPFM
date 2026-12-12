<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\ChemicalRequest;
use App\Models\Tower;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supply requests to the company's main warehouses.
 * requested → approved → partially_received → received   (or rejected / cancelled / closed short).
 */
class ChemicalRequestService
{
    /** @param array<int, array{chemical_id:int, quantity:float}> $lines */
    public function create(User $actor, Tower $site, ?EquipmentPackage $package, ?Carbon $neededBy, ?string $notes, array $lines): ChemicalRequest
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'record'), 403);
        $lines = collect($lines)->filter(fn ($l) => ! empty($l['chemical_id']) && (float) ($l['quantity'] ?? 0) > 0)
            ->groupBy('chemical_id')->map(fn ($g, $id) => ['chemical_id' => (int) $id, 'quantity' => round((float) $g->sum('quantity'), 3)])->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one chemical with a quantity.']);
        }
        if ($package && ! app(StimulationAccess::class)->isStimulationPackage($package)) {
            throw ValidationException::withMessages(['equipment_package_id' => 'Choose a stimulation package.']);
        }

        return DB::transaction(function () use ($actor, $site, $package, $neededBy, $notes, $lines) {
            $request = ChemicalRequest::create([
                'request_no' => $this->nextNumber(), 'tower_id' => $site->id, 'equipment_package_id' => $package?->id, 'status' => 'requested',
                'needed_by' => $neededBy, 'notes' => $notes, 'requested_by' => $actor->id,
            ]);
            $request->lines()->createMany($lines->all());
            app(OperationsAccess::class)->audit($actor, 'stimulation.request.created', 'chemical_request', $request->id, ['lines' => $lines->count()]);

            return $request;
        });
    }

    public function decide(User $actor, ChemicalRequest $request, bool $approve, ?string $note): ChemicalRequest
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'approve'), 403);

        return DB::transaction(function () use ($actor, $request, $approve, $note) {
            $request = ChemicalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'requested') {
                throw ValidationException::withMessages(['status' => 'This request has already been decided.']);
            }
            if (! $approve && trim((string) $note) === '') {
                throw ValidationException::withMessages(['decision_note' => 'Give a reason when rejecting.']);
            }
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note]);
            app(OperationsAccess::class)->audit($actor, 'stimulation.request.'.($approve ? 'approved' : 'rejected'), 'chemical_request', $request->id);

            return $request;
        });
    }

    /** The requester (or an approver) withdraws a request that has not received anything. */
    public function cancel(User $actor, ChemicalRequest $request): ChemicalRequest
    {
        $access = app(StimulationAccess::class);
        abort_unless($request->requested_by === $actor->id || $access->can($actor, 'approve'), 403);

        return DB::transaction(function () use ($actor, $request) {
            $request = ChemicalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($request->status, ['requested', 'approved'], true)) {
                throw ValidationException::withMessages(['status' => 'Only a request that has not received stock can be cancelled.']);
            }
            $request->update(['status' => 'cancelled']);
            app(OperationsAccess::class)->audit($actor, 'stimulation.request.cancelled', 'chemical_request', $request->id);

            return $request;
        });
    }

    /** Accept a partial delivery as final. */
    public function close(User $actor, ChemicalRequest $request): ChemicalRequest
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'approve'), 403);

        return DB::transaction(function () use ($actor, $request) {
            $request = ChemicalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'partially_received') {
                throw ValidationException::withMessages(['status' => 'Only a partly received request can be closed short.']);
            }
            $request->update(['status' => 'closed']);
            app(OperationsAccess::class)->audit($actor, 'stimulation.request.closed', 'chemical_request', $request->id);

            return $request;
        });
    }

    /** Called after every receipt linked to the request. */
    public function refreshStatus(ChemicalRequest $request): void
    {
        $request->load('lines');
        if (! in_array($request->status, ['approved', 'partially_received'], true)) {
            return;
        }
        $received = $request->lines->map->receivedQuantity();
        $complete = $request->lines->every(fn ($l) => $l->receivedQuantity() + 0.0005 >= $l->quantity);
        $status = $complete ? 'received' : ($received->sum() > 0 ? 'partially_received' : 'approved');
        if ($status !== $request->status) {
            $request->update(['status' => $status]);
        }
    }

    private function nextNumber(): string
    {
        $prefix = 'CRQ-'.now()->format('Y').'-';
        $last = ChemicalRequest::where('request_no', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('request_no')->value('request_no');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
