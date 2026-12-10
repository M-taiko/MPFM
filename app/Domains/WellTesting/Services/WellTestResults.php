<?php

namespace App\Domains\WellTesting\Services;

use App\Models\TestVesselTest;
use App\Models\TVTestRequestWell;
use App\Services\WellTestComparison;
use Illuminate\Database\Eloquent\Builder;

/** Read-only result projections. Persisted report/scenario values are never recomputed. */
class WellTestResults
{
    public const METRICS = [
        'oil_rate' => ['Oil rate', 'B/D'], 'gas_rate' => ['Gas rate', 'MMscf/d'],
        'water_cut' => ['Water cut', '%'], 'pressure' => ['Pressure', 'psia'],
        'temperature' => ['Temperature', '°F'], 'gor' => ['GOR', 'scf/STB'],
        'api_gravity' => ['API gravity', '°API'], 'bsw' => ['BS&W', '%'],
        'gas_sg' => ['Gas SG', 'SG'], 'water_sg' => ['Water SG', 'SG'],
    ];

    public const REQUIRED = ['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature'];

    public function aggregate(Builder $query): Builder
    {
        $query->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN excluded=0 THEN 1 ELSE 0 END),0) as included, COALESCE(SUM(CASE WHEN excluded=1 THEN 1 ELSE 0 END),0) as excluded_count');
        $query->selectRaw('SUM(CASE WHEN excluded=0 AND choke_step_id IS NULL THEN 1 ELSE 0 END) as unlinked, MIN(CASE WHEN excluded=0 THEN recorded_at END) as first_at, MAX(CASE WHEN excluded=0 THEN recorded_at END) as last_at');
        foreach (self::METRICS as $key => $meta) {
            $query->selectRaw("AVG(CASE WHEN excluded=0 THEN $key END) as avg_$key, COUNT(CASE WHEN excluded=0 THEN $key END) as n_$key");
        }
        $query->selectRaw('MIN(CASE WHEN excluded=0 THEN oil_rate END) as oil_min, MAX(CASE WHEN excluded=0 THEN oil_rate END) as oil_max, AVG(CASE WHEN excluded=0 THEN oil_rate*oil_rate END) as oil_square');
        $invalid = 'oil_rate IS NULL OR oil_rate<0 OR gas_rate IS NULL OR gas_rate<0 OR water_cut IS NULL OR water_cut<0 OR water_cut>100 OR pressure IS NULL OR pressure<0 OR temperature IS NULL OR temperature< -50 OR temperature>150';

        return $query->selectRaw("COALESCE(SUM(CASE WHEN excluded=0 AND ($invalid) THEN 1 ELSE 0 END),0) as invalid_count");
    }

    public function quality(object $a, bool $open = false, bool $variation = true): array
    {
        $n = (int) $a->included;
        $mean = $this->number($a->avg_oil_rate);
        $cv = null;
        if ($variation && (int) $a->n_oil_rate >= 2 && $mean !== null && abs($mean) > 0) {
            $cv = 100 * sqrt(max(0, (float) $a->oil_square - $mean * $mean)) / abs($mean);
        }
        $issues = [];
        if (! $n) {
            $issues[] = 'No included readings';
        } elseif ($n < (int) config('well_testing.results.minimum_samples', 3)) {
            $issues[] = 'Limited sample count';
        }
        if ($open) {
            $issues[] = 'Step still open';
        }
        if ((int) $a->invalid_count) {
            $issues[] = 'Recorded values missing or outside entry limits';
        }
        if ($cv !== null && $cv > (float) config('well_testing.results.variation_percent', 5)) {
            $issues[] = 'Oil rate variation needs review';
        }

        return ['total' => (int) $a->total, 'included' => $n, 'excluded' => (int) $a->excluded_count, 'invalid' => (int) $a->invalid_count, 'unlinked' => (int) $a->unlinked, 'cv' => $cv, 'oil_min' => $this->number($a->oil_min), 'oil_max' => $this->number($a->oil_max), 'issues' => $issues, 'label' => $issues ? 'Review needed' : 'Screening checks passed', 'optional' => collect(['api_gravity', 'bsw', 'gas_sg', 'water_sg'])->mapWithKeys(fn ($k) => [$k => (int) $a->{'n_'.$k}])->all()];
    }

    public function values(object $a): array
    {
        return collect(array_keys(self::METRICS))->mapWithKeys(fn ($k) => [$k => $this->number($a->{'avg_'.$k})])->all();
    }

    public function stepSource(TVTestRequestWell $well, object $step): array
    {
        $a = $this->aggregate($well->readings()->getQuery()->where('choke_step_id', $step->id))->first();

        return $this->stepFromAggregate($step, $a);
    }

    public function stepFromAggregate(object $step, object $a): array
    {
        return ['key' => 'step:'.$step->id, 'kind' => 'step', 'id' => $step->id, 'label' => $step->label, 'choke' => (float) $step->choke_64ths, 'values' => $this->values($a), 'quality' => $this->quality($a, ! $step->ended_at), 'status' => $step->ended_at ? 'Completed step' : 'Open step', 'first_at' => $a->first_at, 'last_at' => $a->last_at];
    }

    public function simulationSource(object $s): array
    {
        return ['key' => 'simulation:'.$s->id, 'kind' => 'simulation', 'id' => $s->id, 'label' => 'Scenario #'.$s->id, 'choke' => $s->results['target_64ths'] ?? null, 'values' => $s->results['estimates'] ?? [], 'status' => 'Simulated estimate', 'quality' => null, 'model_basis' => $s->results['basis'] ?? 'Saved scenario', 'created_at' => $s->created_at, 'points' => $s->inputs['points'] ?? []];
    }

    public function reportSource(TestVesselTest $report): array
    {
        return ['key' => 'report:'.$report->id, 'kind' => 'report', 'id' => $report->id, 'label' => 'Final report #'.$report->id, 'choke' => null, 'values' => $report->only(array_keys(self::METRICS)), 'status' => ucfirst($report->status), 'quality' => null];
    }

    public function sources(?TVTestRequestWell $well, ?TestVesselTest $report): array
    {
        $steps = $scenarios = null;
        $stepSources = collect();
        $simSources = collect();
        $quality = null;
        $unlinked = null;
        if ($well) {
            $a = $this->aggregate($well->readings()->getQuery())->first();
            $quality = $this->quality($a, false, false);
            // Aggregate raw readings in SQL; never load the full reading history into PHP.
            $groups = $this->aggregate($well->readings()->getQuery())->addSelect('choke_step_id')->groupBy('choke_step_id');
            $steps = $well->chokeSteps()->leftJoinSub($groups, 'r', fn ($j) => $j->on('r.choke_step_id', '=', 'tv_choke_steps.id'))->select('tv_choke_steps.*', 'r.*')->orderBy('choke_64ths')->orderBy('tv_choke_steps.id')->paginate(12, ['*'], 'steps_page')->withQueryString()->fragment('measured');
            $stepSources = $steps->getCollection()->map(fn ($s) => $this->stepFromAggregate($s, $s));
            $scenarios = $well->simulations()->latest('id')->paginate(8, ['*'], 'scenarios_page')->withQueryString()->fragment('simulated');
            $simSources = $scenarios->getCollection()->map(fn ($s) => $this->simulationSource($s));
            if ((int) $a->unlinked) {
                $unlinkedAggregate = $this->aggregate($well->readings()->getQuery()->whereNull('choke_step_id'))->first();
                $unlinked = ['key' => null, 'kind' => 'unlinked', 'id' => null, 'label' => 'Readings without a choke step', 'choke' => null, 'values' => $this->values($unlinkedAggregate), 'quality' => $this->quality($unlinkedAggregate, false, false), 'status' => 'No opening recorded'];
            }
        }

        return compact('steps', 'scenarios', 'stepSources', 'simSources', 'quality', 'unlinked') + ['reportSource' => $report ? $this->reportSource($report) : null];
    }

    public function selection(?TVTestRequestWell $well, ?TestVesselTest $report, string $kind, ?int $id): array
    {
        if ($kind === 'report') {
            abort_unless($report && (! $id || $report->id == $id), 404);

            return $this->reportSource($report);
        }
        abort_unless($well, 404);
        if ($kind === 'step') {
            return $this->stepSource($well, $well->chokeSteps()->findOrFail($id));
        }

        return $this->simulationSource($well->simulations()->findOrFail($id));
    }

    public function comparison(array $values, array $normalized): array
    {
        $rows = app(WellTestComparison::class)->compare($values, $normalized);
        foreach ($rows as $key => &$row) {
            // Percentage-point and temperature differences are more interpretable than relative percentages.
            $row['percent_supported'] = in_array($key, ['oil_rate', 'gas_rate', 'pressure', 'gor']);
            $row['delta_unit'] = in_array($key, ['water_cut', 'bsw']) ? 'percentage points' : self::METRICS[$key][1];
            $p = $row['percent_supported'] ? $row['percent'] : null;
            $row['band'] = $p === null ? 'Unavailable' : (abs($p) <= (float) config('well_testing.results.agreement_percent', 5) ? 'Within screening band' : (abs($p) <= (float) config('well_testing.results.review_percent', 10) ? 'Review difference' : 'Large difference'));
        }

        return $rows;
    }

    public function number(mixed $v): ?float
    {
        return $v !== null && is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
    }
}
