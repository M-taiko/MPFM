<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalLot;
use App\Domains\Stimulation\Models\ChemicalMovement;
use App\Domains\Stimulation\Models\ChemicalRequestLine;
use App\Domains\Stimulation\Models\StimulationOperation;
use App\Models\Tower;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The chemical ledger. Every change of stock is one immutable ChemicalMovement; balances are sums of it.
 *
 *   receipt     site +q                      (arrives from a main company warehouse)
 *   load        site −q   package +q         (goes on board a package, oldest expiry first)
 *   return      package −q   site +q         (unused material comes back to the lot it came from)
 *   adjustment  site ±q                      (stock count correction, reason required)
 *   consumption package −q                   (used in an operation — recorded by phase 3)
 */
class ChemicalStockService
{
    private const EPS = 0.0005;

    // ── Reads ────────────────────────────────────────────────────

    /** Lots with what is left in each at a site (or at every site). Only lots with stock unless $all. */
    public function lotBalances(?Chemical $chemical = null, ?Tower $site = null, bool $all = false): Collection
    {
        $q = ChemicalMovement::query()
            ->selectRaw('chemical_lot_id, sum(site_delta) as remaining')
            ->when($chemical, fn ($q) => $q->where('chemical_id', $chemical->id))
            ->when($site, fn ($q) => $q->where('tower_id', $site->id))
            ->groupBy('chemical_lot_id');
        if (! $all) {
            $q->havingRaw('sum(site_delta) > 0.0005');
        }
        $remaining = $q->pluck('remaining', 'chemical_lot_id');
        if ($remaining->isEmpty()) {
            return collect();
        }

        return ChemicalLot::with(['chemical', 'site'])->whereIn('id', $remaining->keys())->get()
            ->each(fn ($lot) => $lot->remaining = round((float) $remaining[$lot->id], 3))
            ->sortBy(fn ($l) => [$l->expires_on?->timestamp ?? PHP_INT_MAX, $l->id])->values();
    }

    /** Per chemical: usable (not expired), expired, and total at one site or everywhere. */
    public function totals(?Tower $site = null): Collection
    {
        return $this->lotBalances(null, $site)->groupBy('chemical_id')->map(function ($lots) {
            $expired = $lots->filter->isExpired()->sum('remaining');
            $total = $lots->sum('remaining');

            return ['total' => round($total, 3), 'expired' => round($expired, 3), 'usable' => round($total - $expired, 3)];
        });
    }

    /** What a package carries on board right now: lot rows with quantity > 0. */
    public function onBoard(EquipmentPackage $package, ?Chemical $chemical = null): Collection
    {
        $sums = ChemicalMovement::query()->selectRaw('chemical_lot_id, sum(package_delta) as onboard')
            ->where('equipment_package_id', $package->id)
            ->when($chemical, fn ($q) => $q->where('chemical_id', $chemical->id))
            ->groupBy('chemical_lot_id')->havingRaw('sum(package_delta) > 0.0005')->pluck('onboard', 'chemical_lot_id');
        if ($sums->isEmpty()) {
            return collect();
        }

        return ChemicalLot::with(['chemical', 'site'])->whereIn('id', $sums->keys())->get()
            ->each(fn ($lot) => $lot->onboard = round((float) $sums[$lot->id], 3))
            ->sortBy(fn ($l) => [$l->expires_on?->timestamp ?? PHP_INT_MAX, $l->id])->values();
    }

    /** Low stock (usable < reorder level) per site that holds or has held the chemical. */
    public function lowStock(): Collection
    {
        $siteIds = ChemicalLot::query()->distinct()->pluck('tower_id');
        $out = collect();
        foreach (Chemical::where('is_active', true)->whereNotNull('reorder_level')->get() as $chemical) {
            foreach (ChemicalLot::where('chemical_id', $chemical->id)->distinct()->pluck('tower_id') as $siteId) {
                $lots = $this->lotBalances($chemical, Tower::find($siteId), true);
                $usable = $lots->reject->isExpired()->sum('remaining');
                if ($usable + self::EPS < $chemical->reorder_level) {
                    $out->push(['chemical' => $chemical, 'site' => $lots->first()?->site ?? Tower::find($siteId), 'usable' => round($usable, 3)]);
                }
            }
        }

        return $out->sortBy(fn ($r) => $r['usable'] / max(1, $r['chemical']->reorder_level))->values();
    }

    /** Lots that hold stock and are expired or expire within $days. */
    public function expiring(int $days = 60): Collection
    {
        return $this->lotBalances()->filter(fn ($l) => $l->expires_on !== null && $l->expires_on->lte(now()->addDays($days)->endOfDay()))
            ->sortBy('expires_on')->values();
    }

    // ── Writes ───────────────────────────────────────────────────

    public function receive(User $actor, Chemical $chemical, Tower $site, float $qty, ?string $batch, ?Carbon $expires, Carbon $when, ?string $reference = null, ?string $source = null, ?ChemicalRequestLine $line = null, ?string $notes = null): ChemicalMovement
    {
        $this->authorize($actor, 'record');
        $this->positive($qty);

        return DB::transaction(function () use ($actor, $chemical, $site, $qty, $batch, $expires, $when, $reference, $source, $line, $notes) {
            $chemical = $this->lock($chemical);
            if (! $chemical->is_active) {
                throw ValidationException::withMessages(['chemical_id' => "{$chemical->name} is inactive."]);
            }
            if ($expires && $expires->lt(now()->startOfDay())) {
                throw ValidationException::withMessages(['expires_on' => 'Expired material cannot be received into stock.']);
            }
            $batch = trim((string) $batch) ?: 'UNSPECIFIED';
            $lot = ChemicalLot::firstOrNew(['chemical_id' => $chemical->id, 'tower_id' => $site->id, 'batch_no' => $batch]);
            if ($lot->exists && $expires && $lot->expires_on && ! $lot->expires_on->isSameDay($expires)) {
                throw ValidationException::withMessages(['expires_on' => "Batch {$batch} is already in stock here with expiry {$lot->expires_on->format('d M Y')}."]);
            }
            if (! $lot->exists || ($expires && ! $lot->expires_on)) {
                $lot->expires_on = $expires ?? $lot->expires_on;
                $lot->save();
            }
            if ($line) {
                $request = $line->request;
                if (! in_array($request->status, ['approved', 'partially_received'], true) || $request->tower_id !== $site->id || $line->chemical_id !== $chemical->id) {
                    throw ValidationException::withMessages(['chemical_request_line_id' => 'This receipt does not match an approved request for that site and chemical.']);
                }
            }

            $m = ChemicalMovement::create([
                'chemical_id' => $chemical->id, 'chemical_lot_id' => $lot->id, 'tower_id' => $site->id, 'type' => 'receipt',
                'quantity' => $qty, 'site_delta' => $qty, 'package_delta' => 0, 'occurred_at' => $when,
                'reference_no' => $reference, 'source_warehouse' => $source, 'chemical_request_line_id' => $line?->id, 'notes' => $notes, 'recorded_by' => $actor->id,
            ]);
            if ($line) {
                app(ChemicalRequestService::class)->refreshStatus($line->request);
            }
            $this->audit($actor, 'receipt', $m);

            return $m;
        }, 3);
    }

    /** Load onto a package. With no lot given, the oldest usable expiry goes first (FEFO). Returns one movement per lot used. */
    public function load(User $actor, Chemical $chemical, Tower $site, EquipmentPackage $package, float $qty, Carbon $when, ?string $notes = null, ?ChemicalLot $lot = null): Collection
    {
        $this->authorize($actor, 'record');
        $this->positive($qty);

        return DB::transaction(function () use ($actor, $chemical, $site, $package, $qty, $when, $notes, $lot) {
            $chemical = $this->lock($chemical);
            $this->stimulationPackage($package);
            $lots = $this->lotBalances($chemical, $site)->reject->isExpired();
            if ($lot) {
                $lots = $lots->where('id', $lot->id);
                if ($lot->isExpired()) {
                    throw ValidationException::withMessages(['chemical_lot_id' => 'That batch is expired and cannot be loaded.']);
                }
            }
            $available = round($lots->sum('remaining'), 3);
            if ($qty > $available + self::EPS) {
                throw ValidationException::withMessages(['quantity' => "Only {$available} {$chemical->unit} of usable {$chemical->name} is in stock at {$site->name}."]);
            }

            $left = $qty;
            $moves = collect();
            foreach ($lots as $l) {
                if ($left <= self::EPS) {
                    break;
                }
                $take = round(min($left, $l->remaining), 3);
                $moves->push($this->row($actor, $chemical, $l, $site, $package, 'load', $take, -$take, $take, $when, $notes));
                $left = round($left - $take, 3);
            }
            $moves->each(fn ($m) => $this->audit($actor, 'load', $m));

            return $moves;
        }, 3);
    }

    /** Unused material comes back to the lots it was loaded from (oldest expiry first). */
    public function returnToSite(User $actor, Chemical $chemical, EquipmentPackage $package, float $qty, Carbon $when, ?string $notes = null): Collection
    {
        $this->authorize($actor, 'record');
        $this->positive($qty);

        return DB::transaction(function () use ($actor, $chemical, $package, $qty, $when, $notes) {
            $chemical = $this->lock($chemical);
            $this->stimulationPackage($package);
            $onboard = $this->onBoard($package, $chemical);
            $available = round($onboard->sum('onboard'), 3);
            if ($qty > $available + self::EPS) {
                throw ValidationException::withMessages(['quantity' => "{$package->name} only carries {$available} {$chemical->unit} of {$chemical->name}."]);
            }
            $left = $qty;
            $moves = collect();
            foreach ($onboard as $l) {
                if ($left <= self::EPS) {
                    break;
                }
                $take = round(min($left, $l->onboard), 3);
                $moves->push($this->row($actor, $chemical, $l, $l->site, $package, 'return', $take, $take, -$take, $when, $notes));
                $left = round($left - $take, 3);
            }
            $moves->each(fn ($m) => $this->audit($actor, 'return', $m));

            return $moves;
        }, 3);
    }

    /**
     * Chemicals used in a running operation come off the package's on-board stock, oldest expiry first.
     * Material that expired while on board is never drawn.
     */
    public function consume(User $actor, StimulationOperation $op, Chemical $chemical, float $qty, Carbon $when, ?string $notes = null): Collection
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'record', $op->package), 403, 'Your stimulation job does not allow this stock action.');
        $this->positive($qty);

        return DB::transaction(function () use ($actor, $op, $chemical, $qty, $when, $notes) {
            $chemical = $this->lock($chemical);
            $op = StimulationOperation::whereKey($op->id)->lockForUpdate()->firstOrFail();
            if (! $op->isRunning()) {
                throw ValidationException::withMessages(['status' => 'Chemicals can be recorded as used only while the job is in progress.']);
            }
            $lots = $this->onBoard($op->package, $chemical)->reject->isExpired();
            $available = round($lots->sum('onboard'), 3);
            if ($qty > $available + self::EPS) {
                throw ValidationException::withMessages(['quantity' => "{$op->package->name} carries only {$available} {$chemical->unit} of usable {$chemical->name}. Load more onto the package first."]);
            }
            $left = $qty;
            $moves = collect();
            foreach ($lots as $l) {
                if ($left <= self::EPS) {
                    break;
                }
                $take = round(min($left, $l->onboard), 3);
                $moves->push($this->row($actor, $chemical, $l, $l->site, $op->package, 'consumption', $take, 0, -$take, $when, $notes, $op->id));
                $left = round($left - $take, 3);
            }
            $moves->each(fn ($m) => $this->audit($actor, 'consumption', $m));

            return $moves;
        }, 3);
    }

    /** Correct a lot's site balance by a signed amount. A reason is mandatory. */
    public function adjust(User $actor, ChemicalLot $lot, float $delta, string $reason, Carbon $when): ChemicalMovement
    {
        $this->authorize($actor, 'manage_stock');
        if (abs($delta) < self::EPS) {
            throw ValidationException::withMessages(['quantity' => 'The adjustment cannot be zero.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['notes' => 'Give the reason for the adjustment.']);
        }

        return DB::transaction(function () use ($actor, $lot, $delta, $reason, $when) {
            $chemical = $this->lock($lot->chemical);
            $remaining = (float) ChemicalMovement::where('chemical_lot_id', $lot->id)->sum('site_delta');
            if ($delta < 0 && -$delta > $remaining + self::EPS) {
                throw ValidationException::withMessages(['quantity' => 'The lot holds only '.round($remaining, 3)." {$chemical->unit}; it cannot go below zero."]);
            }
            $m = $this->row($actor, $chemical, $lot, $lot->site, null, 'adjustment', abs($delta), $delta, 0, $when, $reason);
            $this->audit($actor, 'adjustment', $m);

            return $m;
        }, 3);
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function row(User $actor, Chemical $chemical, ChemicalLot $lot, Tower $site, ?EquipmentPackage $package, string $type, float $qty, float $siteDelta, float $pkgDelta, Carbon $when, ?string $notes, ?int $operationId = null): ChemicalMovement
    {
        return ChemicalMovement::create([
            'chemical_id' => $chemical->id, 'chemical_lot_id' => $lot->id, 'tower_id' => $site->id, 'equipment_package_id' => $package?->id, 'stimulation_operation_id' => $operationId,
            'type' => $type, 'quantity' => $qty, 'site_delta' => $siteDelta, 'package_delta' => $pkgDelta, 'occurred_at' => $when, 'notes' => $notes, 'recorded_by' => $actor->id,
        ]);
    }

    private function lock(Chemical $chemical): Chemical
    {
        return Chemical::whereKey($chemical->id)->lockForUpdate()->firstOrFail();
    }

    private function authorize(User $actor, string $ability): void
    {
        abort_unless(app(StimulationAccess::class)->can($actor, $ability), 403, 'Your stimulation job does not allow this stock action.');
    }

    private function positive(float $qty): void
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }
    }

    private function stimulationPackage(EquipmentPackage $package): void
    {
        if (! app(StimulationAccess::class)->isStimulationPackage($package)) {
            throw ValidationException::withMessages(['equipment_package_id' => 'Choose a stimulation package.']);
        }
    }

    private function audit(User $actor, string $event, ChemicalMovement $m): void
    {
        app(OperationsAccess::class)->audit($actor, "stimulation.chemical.$event", 'chemical', $m->chemical_id, ['movement_id' => $m->id, 'lot_id' => $m->chemical_lot_id, 'quantity' => $m->quantity, 'site_id' => $m->tower_id, 'package_id' => $m->equipment_package_id]);
    }
}
