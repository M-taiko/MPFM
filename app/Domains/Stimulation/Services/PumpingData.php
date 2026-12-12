<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Stimulation\Models\StimulationOperation;
use App\Domains\Stimulation\Models\StimulationReading;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manual entry of the treatment record (time, treating pressure, rate, cumulative volume).
 * Readings are appended in time order; the cumulative volume is integrated from the rate when it is not typed.
 */
class PumpingData
{
    private const TZ = 'Asia/Dubai';

    public function add(User $actor, StimulationOperation $op, array $d): StimulationReading
    {
        return DB::transaction(fn () => $this->insert($actor, $this->lockRunning($actor, $op), $d));
    }

    /**
     * Paste lines like  "10:05, 2150, 3.5"  or  "2026-12-10 10:05, 2150, 3.5, 120".
     * Columns: time, treating pressure (psi), rate (bpm), [cumulative volume (bbl)].
     * All-or-nothing: one bad line rejects the whole paste and says which line.
     */
    public function import(User $actor, StimulationOperation $op, string $text, ?int $stageId): int
    {
        return DB::transaction(function () use ($actor, $op, $text, $stageId) {
            $op = $this->lockRunning($actor, $op);
            $base = ($op->started_at ?? now())->copy()->setTimezone(self::TZ)->startOfDay();
            $prev = $op->lastReading()?->recorded_at?->copy()->setTimezone(self::TZ);
            $count = 0;
            foreach (preg_split('/\r\n|\r|\n/', trim($text)) as $n => $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $cols = array_map('trim', preg_split('/[,;\t]+/', $line));
                if ($count === 0 && ! is_numeric($cols[1] ?? null) && ! is_numeric($cols[2] ?? null)) {
                    continue; // header row
                }
                if (count($cols) < 3 || ! is_numeric($cols[1]) || ! is_numeric($cols[2]) || (isset($cols[3]) && $cols[3] !== '' && ! is_numeric($cols[3]))) {
                    throw ValidationException::withMessages(['paste' => 'Line '.($n + 1).': expected "time, pressure, rate" (volume optional).']);
                }
                $at = $this->parseTime($cols[0], $base, $prev, $n + 1);
                $this->insert($actor, $op, ['recorded_at' => $at, 'treating_pressure_psi' => $cols[1], 'rate_bpm' => $cols[2], 'cumulative_volume_bbl' => ($cols[3] ?? '') === '' ? null : $cols[3], 'stimulation_stage_id' => $stageId], 'Line '.($n + 1).': ');
                $prev = $at->copy()->setTimezone(self::TZ);
                $count++;
            }
            if ($count === 0) {
                throw ValidationException::withMessages(['paste' => 'No readings found in the pasted text.']);
            }

            return $count;
        });
    }

    /**
     * Correct a reading while the job runs. It must stay between its neighbours in time and cumulative volume,
     * so the record keeps making physical sense.
     */
    public function update(User $actor, StimulationOperation $op, StimulationReading $reading, array $d): StimulationReading
    {
        return DB::transaction(function () use ($actor, $op, $reading, $d) {
            $op = $this->lockRunning($actor, $op);
            abort_unless($reading->stimulation_operation_id === $op->id, 404);
            $access = app(StimulationAccess::class);
            abort_unless($reading->recorded_by === $actor->id || $access->can($actor, 'operate', $op->package), 403, 'Only the person who recorded it, or an operator, can edit a reading.');

            $when = Carbon::parse($d['recorded_at'], self::TZ)->utc();
            $prev = $op->readings()->where('id', '!=', $reading->id)->where(fn ($q) => $q->where('recorded_at', '<', $reading->recorded_at)->orWhere(fn ($q) => $q->where('recorded_at', $reading->recorded_at)->where('id', '<', $reading->id)))->reorder()->orderByDesc('recorded_at')->orderByDesc('id')->first();
            $next = $op->readings()->where('id', '!=', $reading->id)->where(fn ($q) => $q->where('recorded_at', '>', $reading->recorded_at)->orWhere(fn ($q) => $q->where('recorded_at', $reading->recorded_at)->where('id', '>', $reading->id)))->reorder()->orderBy('recorded_at')->orderBy('id')->first();
            $fail = fn (string $field, string $msg) => throw ValidationException::withMessages([$field => $msg]);
            if ($when->gt(now()->addMinutes(2))) {
                $fail('recorded_at', 'The time cannot be in the future.');
            }
            if ($op->started_at && $when->lt($op->started_at)) {
                $fail('recorded_at', 'The time is before the job started.');
            }
            if (($prev && $when->lt($prev->recorded_at)) || ($next && $when->gt($next->recorded_at))) {
                $fail('recorded_at', 'The time must stay between the readings before and after it.');
            }
            $pressure = (float) $d['treating_pressure_psi'];
            $rate = (float) $d['rate_bpm'];
            if ($pressure < 0 || $pressure > 40000 || $rate < 0 || $rate > 500) {
                $fail('treating_pressure_psi', 'Pressure or rate is outside a believable range.');
            }
            $cum = isset($d['cumulative_volume_bbl']) && $d['cumulative_volume_bbl'] !== '' ? (float) $d['cumulative_volume_bbl'] : $reading->cumulative_volume_bbl;
            if (($prev && $cum + 0.005 < $prev->cumulative_volume_bbl) || ($next && $cum - 0.005 > $next->cumulative_volume_bbl)) {
                $fail('cumulative_volume_bbl', 'Cumulative volume must stay between the readings before and after it ('.($prev?->cumulative_volume_bbl ?? 0).' – '.($next?->cumulative_volume_bbl ?? '∞').' bbl).');
            }
            $stageId = $d['stimulation_stage_id'] ?? null;
            if ($stageId && ! $op->stages()->whereKey($stageId)->exists()) {
                $fail('stimulation_stage_id', 'That stage does not belong to this job.');
            }
            $reading->update([
                'recorded_at' => $when, 'treating_pressure_psi' => $pressure, 'rate_bpm' => $rate, 'cumulative_volume_bbl' => round($cum, 2),
                'stimulation_stage_id' => $stageId ?: null,
                'annulus_pressure_psi' => isset($d['annulus_pressure_psi']) && $d['annulus_pressure_psi'] !== '' ? $d['annulus_pressure_psi'] : null,
                'bhp_psi' => isset($d['bhp_psi']) && $d['bhp_psi'] !== '' ? $d['bhp_psi'] : null,
            ]);

            return $reading;
        });
    }

    public function delete(User $actor, StimulationOperation $op, StimulationReading $reading): void
    {
        DB::transaction(function () use ($actor, $op, $reading) {
            $op = StimulationOperation::whereKey($op->id)->lockForUpdate()->firstOrFail();
            abort_unless($reading->stimulation_operation_id === $op->id, 404);
            $access = app(StimulationAccess::class);
            abort_unless($access->can($actor, 'record', $op->package) && ($reading->recorded_by === $actor->id || $access->can($actor, 'operate', $op->package)), 403);
            if (! $op->isRunning()) {
                throw ValidationException::withMessages(['status' => 'Readings can only be removed while the job is running.']);
            }
            $reading->delete();
        });
    }

    // ── internals ────────────────────────────────────────────────

    private function lockRunning(User $actor, StimulationOperation $op): StimulationOperation
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'record', $op->package), 403, 'Your stimulation job does not allow recording pumping data.');
        $op = StimulationOperation::whereKey($op->id)->lockForUpdate()->firstOrFail();
        if (! $op->isRunning()) {
            throw ValidationException::withMessages(['status' => 'Pumping data can only be recorded while the job is in progress.']);
        }

        return $op;
    }

    private function insert(User $actor, StimulationOperation $op, array $d, string $at = ''): StimulationReading
    {
        $when = $d['recorded_at'] instanceof Carbon ? $d['recorded_at']->copy()->utc() : Carbon::parse($d['recorded_at'], self::TZ)->utc();
        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages([$at !== '' ? 'paste' : $field => $at.$msg]);
        if ($when->gt(now()->addMinutes(2))) {
            $fail('recorded_at', 'The time cannot be in the future.');
        }
        if ($op->started_at && $when->lt($op->started_at)) {
            $fail('recorded_at', 'The time is before the job started ('.$op->started_at->copy()->setTimezone(self::TZ)->format('d M H:i').').');
        }
        $last = $op->lastReading();
        if ($last && $when->lt($last->recorded_at)) {
            $fail('recorded_at', 'Readings must be entered in time order — the last one is at '.$last->recorded_at->copy()->setTimezone(self::TZ)->format('d M H:i').'.');
        }
        $pressure = (float) $d['treating_pressure_psi'];
        $rate = (float) $d['rate_bpm'];
        if ($pressure < 0 || $pressure > 40000 || $rate < 0 || $rate > 500) {
            $fail('treating_pressure_psi', 'Pressure or rate is outside a believable range.');
        }
        $prevCum = $last ? $last->cumulative_volume_bbl : 0.0;
        if (isset($d['cumulative_volume_bbl']) && $d['cumulative_volume_bbl'] !== '' && $d['cumulative_volume_bbl'] !== null) {
            $cum = (float) $d['cumulative_volume_bbl'];
            if ($cum + 0.005 < $prevCum) {
                $fail('cumulative_volume_bbl', "Cumulative volume cannot go down (it was {$prevCum} bbl).");
            }
        } else {
            // rate × minutes since the previous reading (bpm × min = bbl)
            $minutes = $last ? max(0, $when->timestamp - $last->recorded_at->timestamp) / 60 : 0;   // whole seconds: stored times have none
            $cum = $prevCum + $rate * $minutes;
        }
        $stageId = $d['stimulation_stage_id'] ?? null;
        if ($stageId && ! $op->stages()->whereKey($stageId)->exists()) {
            $fail('stimulation_stage_id', 'That stage does not belong to this job.');
        }
        $stageId = $stageId ?: ($last?->stimulation_stage_id);   // keep pumping the same stage unless told otherwise

        return $op->readings()->create([
            'stimulation_stage_id' => $stageId, 'recorded_at' => $when, 'treating_pressure_psi' => $pressure,
            'annulus_pressure_psi' => isset($d['annulus_pressure_psi']) && $d['annulus_pressure_psi'] !== '' ? $d['annulus_pressure_psi'] : null,
            'bhp_psi' => isset($d['bhp_psi']) && $d['bhp_psi'] !== '' ? $d['bhp_psi'] : null,
            'rate_bpm' => $rate, 'cumulative_volume_bbl' => round($cum, 2), 'recorded_by' => $actor->id,
        ]);
    }

    private function parseTime(string $raw, Carbon $base, ?Carbon $prev, int $line): Carbon
    {
        try {
            if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $raw)) {
                $t = $base->copy()->setTimeFromTimeString($raw);
                // times without a date roll over midnight when they go backwards
                $floor = $prev ?? $base;
                while ($t->lt($floor)) {
                    $t->addDay();
                }

                return $t->utc();
            }

            return Carbon::parse($raw, self::TZ)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['paste' => "Line {$line}: cannot read the time \"{$raw}\"."]);
        }
    }
}
