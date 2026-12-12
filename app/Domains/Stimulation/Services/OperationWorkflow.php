<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\StimulationOperation;
use App\Domains\Stimulation\Models\StimulationStage;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * planned → in_progress → completed (awaiting approval) → approved      (planned / in_progress → cancelled)
 *
 * The operator plans and runs the job on their own authority; the supervisor approves the finished job
 * (or sends it back for correction) and fills in the evaluation.
 */
class OperationWorkflow
{
    /** @param array<int, array<string, mixed>> $stages */
    public function create(User $actor, array $data, array $stages, bool $startNow = false): StimulationOperation
    {
        $package = EquipmentPackage::with('department')->findOrFail($data['equipment_package_id']);
        $this->allow($actor, 'operate', $package);
        $this->assertStimulationPackage($package);
        $this->assertGeometry($data);
        $stages = $this->cleanStages($stages);

        return DB::transaction(function () use ($actor, $data, $stages, $startNow) {
            $op = StimulationOperation::create($this->fields($data) + ['operation_no' => $this->nextNumber(), 'status' => 'planned', 'created_by' => $actor->id]);
            foreach ($stages as $i => $s) {
                unset($s['id']);
                $op->stages()->create($s + ['seq' => $i + 1]);
            }
            $this->audit($actor, 'created', $op);
            if ($startNow) {
                return $this->start($actor, $op, now());
            }

            return $op;
        });
    }

    /** Edit the plan; allowed until the job is finished. Stages that already carry pumping data cannot be removed. */
    public function update(User $actor, StimulationOperation $op, array $data, array $stages): StimulationOperation
    {
        $this->allow($actor, 'operate', $op->package);
        $this->assertGeometry($data);
        $stages = $this->cleanStages($stages);

        return DB::transaction(function () use ($actor, $op, $data, $stages) {
            $op = $this->lock($op);
            if (! in_array($op->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages(['status' => 'A finished job can no longer be edited.']);
            }
            if ((int) $data['equipment_package_id'] !== $op->equipment_package_id || (int) $data['oil_string_id'] !== $op->oil_string_id) {
                if ($op->readings()->exists()) {
                    throw ValidationException::withMessages(['oil_string_id' => 'The well and package cannot change once pumping data exists.']);
                }
                $newPackage = EquipmentPackage::with('department')->findOrFail($data['equipment_package_id']);
                $this->allow($actor, 'operate', $newPackage);
                $this->assertStimulationPackage($newPackage);
            }
            $op->update($this->fields($data));

            $keep = [];
            foreach ($stages as $i => $s) {
                $id = $s['id'] ?? null;
                unset($s['id']);
                $row = $id ? $op->stages()->whereKey($id)->first() : null;
                if ($row) {
                    $row->update($s + ['seq' => 1000 + $i]);   // park the order first: seq is unique
                } else {
                    $row = $op->stages()->create($s + ['seq' => 1000 + $i]);
                }
                $keep[] = $row->id;
            }
            foreach ($op->stages()->whereNotIn('id', $keep)->get() as $gone) {
                if ($gone->readings()->exists()) {
                    throw ValidationException::withMessages(['stages' => "Stage \"{$gone->name}\" already has pumping data and cannot be removed."]);
                }
                $gone->delete();
            }
            foreach ($op->stages()->orderBy('seq')->get() as $i => $stage) {
                $stage->update(['seq' => $i + 1]);
            }
            $this->audit($actor, 'updated', $op);

            return $op;
        });
    }

    /** Add one stage at the end of a planned or running job (e.g. an extra diverter decided on site). */
    public function addStage(User $actor, StimulationOperation $op, array $data): StimulationStage
    {
        $this->allow($actor, 'operate', $op->package);
        $stage = $this->cleanStages([$data])[0];
        unset($stage['id']);

        return DB::transaction(function () use ($actor, $op, $stage) {
            $op = $this->lock($op);
            if (! in_array($op->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages(['stages' => 'Stages can only be added to a planned or running job.']);
            }
            $row = $op->stages()->create($stage + ['seq' => ((int) $op->stages()->max('seq')) + 1]);
            $this->audit($actor, 'stage_added', $op);

            return $row;
        });
    }

    /** Change a stage's name, type, fluid and planned figures. Recorded pumping data stays attached to it. */
    public function updateStage(User $actor, StimulationOperation $op, StimulationStage $stage, array $data): StimulationStage
    {
        $this->allow($actor, 'operate', $op->package);
        abort_unless($stage->stimulation_operation_id === $op->id, 404);
        $fields = $this->cleanStages([$data])[0];
        unset($fields['id']);

        return DB::transaction(function () use ($actor, $op, $stage, $fields) {
            $op = $this->lock($op);
            if (! in_array($op->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages(['stages' => 'Stages can only be edited on a planned or running job.']);
            }
            $stage->update($fields);
            $this->audit($actor, 'stage_updated', $op);

            return $stage;
        });
    }

    /** Remove a stage that has no pumping data. */
    public function removeStage(User $actor, StimulationOperation $op, StimulationStage $stage): void
    {
        $this->allow($actor, 'operate', $op->package);
        abort_unless($stage->stimulation_operation_id === $op->id, 404);

        DB::transaction(function () use ($actor, $op, $stage) {
            $op = $this->lock($op);
            if (! in_array($op->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages(['stages' => 'Stages can only be removed from a planned or running job.']);
            }
            if ($stage->readings()->exists()) {
                throw ValidationException::withMessages(['stages' => "Stage \"{$stage->name}\" already has pumping data and cannot be removed."]);
            }
            if ($op->stages()->count() <= 1) {
                throw ValidationException::withMessages(['stages' => 'A job needs at least one stage.']);
            }
            $stage->delete();
            foreach ($op->stages()->orderBy('seq')->get() as $i => $s) {
                $s->update(['seq' => $i + 1]);
            }
            $this->audit($actor, 'stage_removed', $op);
        });
    }

    public function start(User $actor, StimulationOperation $op, Carbon $at): StimulationOperation
    {
        $this->allow($actor, 'operate', $op->package);

        return DB::transaction(function () use ($actor, $op, $at) {
            $op = $this->lock($op);
            if ($op->status !== 'planned') {
                throw ValidationException::withMessages(['status' => 'Only a planned job can be started.']);
            }
            if ($at->gt(now()->addMinutes(2))) {
                throw ValidationException::withMessages(['started_at' => 'The start time cannot be in the future.']);
            }
            $package = $op->package;
            if ($package->status !== 'available') {
                throw ValidationException::withMessages(['status' => "Package {$package->name} is {$package->status} and cannot run a job."]);
            }
            $clash = StimulationOperation::where('equipment_package_id', $package->id)->where('status', 'in_progress')->whereKeyNot($op->id)->first();
            if ($clash) {
                throw ValidationException::withMessages(['status' => "Package {$package->name} is already running {$clash->operation_no}. Complete it first."]);
            }
            $op->update(['status' => 'in_progress', 'started_at' => $at, 'started_by' => $actor->id, 'return_note' => null]);
            $this->audit($actor, 'started', $op);

            return $op;
        });
    }

    public function complete(User $actor, StimulationOperation $op, ?string $summary): StimulationOperation
    {
        $this->allow($actor, 'operate', $op->package);

        return DB::transaction(function () use ($actor, $op, $summary) {
            $op = $this->lock($op);
            if ($op->status !== 'in_progress') {
                throw ValidationException::withMessages(['status' => 'Only a running job can be completed.']);
            }
            $last = $op->lastReading();
            if (! $last) {
                throw ValidationException::withMessages(['status' => 'Record the pumping data before completing the job.']);
            }
            $op->update(['status' => 'completed', 'ended_at' => $last->recorded_at, 'completed_by' => $actor->id, 'summary' => $summary ?: $op->summary]);
            $this->audit($actor, 'completed', $op);

            return $op;
        });
    }

    public function approve(User $actor, StimulationOperation $op, ?string $note): StimulationOperation
    {
        $this->allow($actor, 'approve', $op->package);

        return DB::transaction(function () use ($actor, $op, $note) {
            $op = $this->lock($op);
            if ($op->status !== 'completed') {
                throw ValidationException::withMessages(['status' => 'Only a completed job can be approved.']);
            }
            $op->update(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'approval_note' => $note]);
            $this->audit($actor, 'approved', $op);

            return $op;
        });
    }

    /** The supervisor is not satisfied: the job goes back to the operator. */
    public function sendBack(User $actor, StimulationOperation $op, string $note): StimulationOperation
    {
        $this->allow($actor, 'approve', $op->package);
        if (trim($note) === '') {
            throw ValidationException::withMessages(['return_note' => 'Tell the operator what to correct.']);
        }

        return DB::transaction(function () use ($actor, $op, $note) {
            $op = $this->lock($op);
            if ($op->status !== 'completed') {
                throw ValidationException::withMessages(['status' => 'Only a job awaiting approval can be sent back.']);
            }
            $op->update(['status' => 'in_progress', 'ended_at' => null, 'completed_by' => null, 'return_note' => $note, 'returned_at' => now()]);
            $this->audit($actor, 'returned', $op);

            return $op;
        });
    }

    /** An approved job turns out to need a correction: the supervisor reopens it (reason required). Evaluation is kept. */
    public function reopen(User $actor, StimulationOperation $op, string $note): StimulationOperation
    {
        $this->allow($actor, 'approve', $op->package);
        if (trim($note) === '') {
            throw ValidationException::withMessages(['return_note' => 'Give the reason for reopening the job.']);
        }

        return DB::transaction(function () use ($actor, $op, $note) {
            $op = $this->lock($op);
            if ($op->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Only an approved job can be reopened.']);
            }
            $clash = StimulationOperation::where('equipment_package_id', $op->equipment_package_id)->where('status', 'in_progress')->whereKeyNot($op->id)->first();
            if ($clash) {
                throw ValidationException::withMessages(['status' => "Package {$op->package->name} is running {$clash->operation_no}. Complete it before reopening this job."]);
            }
            $op->update(['status' => 'in_progress', 'ended_at' => null, 'completed_by' => null, 'approved_by' => null, 'approved_at' => null, 'approval_note' => null, 'return_note' => $note, 'returned_at' => now()]);
            $this->audit($actor, 'reopened', $op);

            return $op;
        });
    }

    public function cancel(User $actor, StimulationOperation $op, string $reason): StimulationOperation
    {
        $this->allow($actor, 'operate', $op->package);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'Give the reason for cancelling.']);
        }

        return DB::transaction(function () use ($actor, $op, $reason) {
            $op = $this->lock($op);
            if (! in_array($op->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages(['status' => 'Only a planned or running job can be cancelled.']);
            }
            $op->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
            $this->audit($actor, 'cancelled', $op);

            return $op;
        });
    }

    /** Result of the job: pre/post well-test rates (from a test or typed), skin / PI, outcome. */
    public function evaluate(User $actor, StimulationOperation $op, array $data): StimulationOperation
    {
        $this->allow($actor, 'approve', $op->package);

        return DB::transaction(function () use ($actor, $op, $data) {
            $op = $this->lock($op);
            if (! $op->isFinished()) {
                throw ValidationException::withMessages(['status' => 'Evaluate a job after it has been completed.']);
            }
            $rates = app(WellTestRates::class);
            foreach (['pre', 'post'] as $side) {
                if (! empty($data["{$side}_ref"])) {
                    $test = $rates->find($data["{$side}_ref"], $op->well);
                    if (! $test) {
                        throw ValidationException::withMessages(["{$side}_ref" => 'That test does not belong to this well.']);
                    }
                    $data["{$side}_oil_rate"] = $test['oil'];
                    $data["{$side}_gas_rate"] = $test['gas'];
                    $data["{$side}_water_cut"] = $test['water_cut'];
                }
            }
            $op->fill(array_intersect_key($data, array_flip([
                'pre_ref', 'post_ref', 'pre_oil_rate', 'pre_gas_rate', 'pre_water_cut', 'post_oil_rate', 'post_gas_rate', 'post_water_cut',
                'skin_before', 'skin_after', 'pi_before', 'pi_after', 'outcome', 'evaluation_notes',
            ])));
            if (! $op->outcome) {
                $op->outcome = $op->suggestedOutcome();
            }
            $op->fill(['evaluated_by' => $actor->id, 'evaluated_at' => now()])->save();
            $this->audit($actor, 'evaluated', $op);

            return $op;
        });
    }

    // ── helpers ──────────────────────────────────────────────────

    private function fields(array $d): array
    {
        return array_intersect_key($d, array_flip(['operation_type', 'oil_string_id', 'equipment_package_id', 'objective', 'formation', 'interval_top_m', 'interval_bottom_m', 'max_treating_pressure_psi', 'design_rate_bpm', 'displacement_volume_bbl', 'planned_date']));
    }

    private function cleanStages(array $stages): array
    {
        $num = fn ($s, $k) => isset($s[$k]) && $s[$k] !== '' ? $s[$k] : null;
        $clean = [];
        foreach ($stages as $s) {
            if (trim((string) ($s['name'] ?? '')) === '') {
                continue;
            }
            $clean[] = [
                'id' => ! empty($s['id']) ? (int) $s['id'] : null,
                'name' => trim($s['name']), 'stage_type' => $s['stage_type'] ?? 'other', 'fluid' => $s['fluid'] ?? null,
                'chemical_id' => ! empty($s['chemical_id']) ? (int) $s['chemical_id'] : null,
                'planned_volume_bbl' => $num($s, 'planned_volume_bbl'), 'planned_rate_bpm' => $num($s, 'planned_rate_bpm'),
                'planned_max_pressure_psi' => $num($s, 'planned_max_pressure_psi'), 'notes' => $s['notes'] ?? null,
            ];
        }
        if (! $clean) {
            throw ValidationException::withMessages(['stages' => 'Add at least one stage to the job.']);
        }

        return $clean;
    }

    private function assertGeometry(array $d): void
    {
        $top = $d['interval_top_m'] ?? null;
        $bottom = $d['interval_bottom_m'] ?? null;
        if ($top !== null && $top !== '' && $bottom !== null && $bottom !== '' && (float) $bottom < (float) $top) {
            throw ValidationException::withMessages(['interval_bottom_m' => 'The bottom of the interval must be deeper than the top.']);
        }
    }

    private function assertStimulationPackage(EquipmentPackage $package): void
    {
        if (! app(StimulationAccess::class)->isStimulationPackage($package)) {
            throw ValidationException::withMessages(['equipment_package_id' => 'Choose a stimulation package.']);
        }
    }

    private function lock(StimulationOperation $op): StimulationOperation
    {
        return StimulationOperation::whereKey($op->id)->lockForUpdate()->firstOrFail();
    }

    private function allow(User $actor, string $ability, EquipmentPackage $package): void
    {
        abort_unless(app(StimulationAccess::class)->can($actor, $ability, $package), 403, 'Your stimulation job does not allow this action.');
    }

    private function nextNumber(): string
    {
        $prefix = 'STO-'.now()->format('Y').'-';
        $last = StimulationOperation::withTrashed()->where('operation_no', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('operation_no')->value('operation_no');

        return $prefix.str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function audit(User $actor, string $event, StimulationOperation $op): void
    {
        app(OperationsAccess::class)->audit($actor, "stimulation.operation.$event", 'stimulation_operation', $op->id, ['no' => $op->operation_no, 'status' => $op->status]);
    }
}
