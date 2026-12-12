<?php

namespace App\Domains\Stimulation\Services;

use App\Models\OilString;
use App\Models\TestVesselTest;
use App\Models\WellTest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The well's measured rates, from both places the platform keeps them:
 *   tv:ID — live well tests (test vessel)       mp:ID — MPFM log tests (rates in the calculated metrics)
 * Used to compare production before and after a stimulation job.
 */
class WellTestRates
{
    /** @return Collection<int, array{ref:string,source:string,label:string,date:mixed,oil:?float,gas:?float,water_cut:?float}> newest first */
    public function forWell(OilString $well): Collection
    {
        $tv = TestVesselTest::where('oil_string_id', $well->id)->whereNotNull('oil_rate')->get()
            ->map(fn ($t) => $this->row('tv', $t->id, 'Live well test', $t->test_date, $t->oil_rate, $t->gas_rate, $t->water_cut));
        $names = array_values(array_filter([$well->name, $well->code]));
        $mp = WellTest::whereIn('wellhead_string', $names)->whereNotNull('calculated_metrics')->get()
            ->filter(fn ($t) => isset($t->calculated_metrics['oil_rate']))
            ->map(fn ($t) => $this->row('mp', $t->id, 'MPFM test', $t->test_date, $t->calculated_metrics['oil_rate'] ?? null, $t->calculated_metrics['gas_rate'] ?? null, $t->calculated_metrics['water_cut'] ?? null));

        return $tv->concat($mp)->sortByDesc(fn ($r) => $r['date'])->values();
    }

    public function find(string $ref, OilString $well): ?array
    {
        return $this->forWell($well)->firstWhere('ref', $ref);
    }

    private function row(string $src, int $id, string $label, $date, $oil, $gas, $wc): array
    {
        $f = fn ($v) => $v === null || $v === '' ? null : round((float) $v, 2);

        return ['ref' => "$src:$id", 'source' => $src, 'label' => "$label #$id", 'date' => Carbon::parse($date), 'oil' => $f($oil), 'gas' => $f($gas), 'water_cut' => $f($wc)];
    }
}
