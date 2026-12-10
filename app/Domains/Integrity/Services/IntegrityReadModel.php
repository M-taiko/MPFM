<?php

namespace App\Domains\Integrity\Services;

use App\Models\IntegrityAssessment;
use App\Models\OilString;
use App\Models\WellBarrierElement;
use App\Models\WellheadCheck;
use App\Models\WellheadCheckItem;
use App\Models\WellIntegrityAnnulus;
use App\Models\WellIntegrityAnnulusReading;
use App\Models\WellIntegrityAnomaly;
use App\Models\WellIntegrityInspection;
use App\Models\WellIntegrityProfile;
use Illuminate\Support\Carbon;

class IntegrityReadModel
{
    public function refresh(int $id): void
    {
        $well = OilString::with(['tower.oilField', 'integrityProfile', 'integrityAnnuli.readings' => fn ($q) => $q->reorder()->orderByDesc('reading_date')->orderByDesc('id')->limit(6), 'barrierElements', 'integrityInspections', 'integrityAnomalies', 'wellheadChecks' => fn ($q) => $q->limit(8), 'wellheadChecks.items'])->find($id);
        if (! $well) {
            IntegrityAssessment::where('oil_string_id', $id)->delete();

            return;
        }
        foreach ($well->integrityAnnuli as $annulus) {
            $annulus->setRelation('readings', $annulus->readings->sortBy('reading_date')->values());
        }
        $a = app(WellIntegrityAssessor::class)->assess($well);
        IntegrityAssessment::updateOrCreate(['oil_string_id' => $id], ['status_key' => $a['key'], 'score' => $a['score'] ?? null, 'failed_count' => $a['counts']['failed'] ?? 0, 'assessment' => json_decode(json_encode($a, JSON_THROW_ON_ERROR), true), 'computed_at' => now()]);
    }

    public function query()
    {
        return OilString::with(['tower.oilField', 'integritySnapshot'])->leftJoin('integrity_assessment_cache as assessment', 'assessment.oil_string_id', '=', 'oil_strings.id')->select('oil_strings.*')->orderByRaw("CASE COALESCE(assessment.status_key,'none') WHEN 'red' THEN 0 WHEN 'amber' THEN 1 WHEN 'none' THEN 2 ELSE 3 END")->orderBy('oil_strings.name');
    }

    public function row(OilString $well): array
    {
        $a = $well->integritySnapshot?->assessment;
        if (! $a) {
            $a = app(WellIntegrityAssessor::class)->assess($well);
        } else {
            if (isset($a['profile']) && is_array($a['profile'])) {
                $a['profile'] = (new WellIntegrityProfile)->newFromBuilder($a['profile']);
            }
            foreach ($a['annuli'] as &$annulus) {
                $readings = WellIntegrityAnnulusReading::hydrate($annulus['readings'] ?? []);
                $annulus['readings'] = $readings;
                $annulus['last'] = isset($annulus['last']) ? (new WellIntegrityAnnulusReading)->newFromBuilder($annulus['last']) : null;
                $attrs = $annulus['model'];
                unset($attrs['readings']);
                $annulus['model'] = (new WellIntegrityAnnulus)->newFromBuilder($attrs);
                $annulus['model']->setRelation('readings', $readings);
            }unset($annulus);
            foreach ($a['envelopes'] as &$envelope) {
                foreach (['els', 'failed', 'degraded', 'overdue', 'untested'] as $key) {
                    $envelope[$key] = WellBarrierElement::hydrate($envelope[$key] ?? []);
                }
            }unset($envelope);
            foreach (['inspections' => WellIntegrityInspection::class, 'anomalies' => WellIntegrityAnomaly::class, 'all_anomalies' => WellIntegrityAnomaly::class] as $key => $model) {
                $a[$key] = $model::hydrate($a[$key] ?? []);
            }
            $hydrateCheck = function (array $attrs) {
                $items = $attrs['items'] ?? [];
                unset($attrs['items']);
                $check = (new WellheadCheck)->newFromBuilder($attrs);
                $check->setRelation('items', WellheadCheckItem::hydrate($items));

                return $check;
            };
            $a['checks'] = collect($a['checks'] ?? [])->map($hydrateCheck);
            $a['latest_check'] = isset($a['latest_check']) ? $hydrateCheck($a['latest_check']) : null;
            $a['next_review'] = isset($a['next_review']) ? Carbon::parse($a['next_review']) : null;
        }

        return ['well' => $well, 'a' => $a];
    }

    public function rows(int $limit = 100)
    {
        return $this->query()->limit($limit)->get()->map(fn ($well) => $this->row($well));
    }
}
