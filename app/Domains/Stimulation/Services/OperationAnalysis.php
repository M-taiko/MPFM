<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Stimulation\Models\StimulationOperation;

/** What the pumping record says: totals, per-stage actuals, pressure-limit exceedances and the data the replay draws. */
class OperationAnalysis
{
    public function stats(StimulationOperation $op): array
    {
        $readings = $op->readings()->get();
        $stages = $op->stages()->get();
        if ($readings->isEmpty()) {
            return ['count' => 0, 'volume' => 0.0, 'max_pressure' => null, 'max_pressure_at' => null, 'avg_rate' => null, 'max_rate' => null, 'minutes' => 0.0, 'over_limit' => 0, 'stages' => $this->emptyStages($stages)];
        }
        $first = $readings->first();
        $last = $readings->last();
        $minutes = max(0, $first->recorded_at->diffInSeconds($last->recorded_at)) / 60;
        $peak = $readings->sortByDesc('treating_pressure_psi')->first();
        $limit = $op->max_treating_pressure_psi;

        $byStage = [];
        $prevCum = 0.0;
        foreach ($readings as $r) {
            $key = $r->stimulation_stage_id ?? 0;
            $byStage[$key]['rows'][] = $r;
            $byStage[$key]['before'] ??= $prevCum;
            $prevCum = $r->cumulative_volume_bbl;
        }
        $perStage = [];
        foreach ($stages as $s) {
            $rows = collect($byStage[$s->id]['rows'] ?? []);
            $actual = $rows->isEmpty() ? null : round($rows->last()->cumulative_volume_bbl - $byStage[$s->id]['before'], 2);
            $dur = $rows->count() > 1 ? $rows->first()->recorded_at->diffInSeconds($rows->last()->recorded_at) / 60 : 0;
            $perStage[] = [
                'stage' => $s, 'planned' => $s->planned_volume_bbl, 'actual' => $actual,
                'pct' => $s->planned_volume_bbl > 0 && $actual !== null ? round($actual / $s->planned_volume_bbl * 100) : null,
                'start' => $rows->first()?->recorded_at, 'end' => $rows->last()?->recorded_at,
                'max_pressure' => $rows->max('treating_pressure_psi'),
                'avg_rate' => $dur > 0 ? round($actual / $dur, 2) : ($rows->isNotEmpty() ? round($rows->avg('rate_bpm'), 2) : null),
            ];
        }

        return [
            'count' => $readings->count(), 'volume' => round($last->cumulative_volume_bbl, 2),
            'max_pressure' => $peak->treating_pressure_psi, 'max_pressure_at' => $peak->recorded_at,
            'avg_rate' => $minutes > 0 ? round($last->cumulative_volume_bbl / $minutes, 2) : round($readings->avg('rate_bpm'), 2),
            'max_rate' => $readings->max('rate_bpm'), 'minutes' => round($minutes, 1),
            'over_limit' => $limit ? $readings->where('treating_pressure_psi', '>', $limit)->count() : 0,
            'stages' => $perStage,
        ];
    }

    /** JSON for the replay: minutes from the first reading, pressure, rate, cumulative volume, stage. */
    public function chart(StimulationOperation $op): array
    {
        $readings = $op->readings()->get();
        $stages = $op->stages()->get();
        $t0 = $readings->first()?->recorded_at;

        return [
            'stages' => $stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->typeLabel(), 'color' => $s->color(), 'planned' => $s->planned_volume_bbl])->values(),
            'readings' => $readings->map(fn ($r) => [
                't' => round($t0->diffInSeconds($r->recorded_at) / 60, 2), 'p' => $r->treating_pressure_psi, 'r' => $r->rate_bpm, 'v' => $r->cumulative_volume_bbl, 's' => $r->stimulation_stage_id,
                'clock' => $r->recorded_at->copy()->setTimezone('Asia/Dubai')->format('H:i'),
            ])->values(),
            'limit' => $op->max_treating_pressure_psi,
            'designRate' => $op->design_rate_bpm,
            'displacement' => $op->displacement_volume_bbl,
            'interval' => ['top' => $op->interval_top_m, 'bottom' => $op->interval_bottom_m],
            'totalPlanned' => round((float) $stages->sum('planned_volume_bbl'), 2),
        ];
    }

    private function emptyStages($stages): array
    {
        return $stages->map(fn ($s) => ['stage' => $s, 'planned' => $s->planned_volume_bbl, 'actual' => null, 'pct' => null, 'start' => null, 'end' => null, 'max_pressure' => null, 'avg_rate' => null])->all();
    }
}
