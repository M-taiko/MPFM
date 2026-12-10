<?php

namespace App\Domains\WellTesting\Http;

use App\Http\Controllers\Controller;
use App\Models\EquipmentCertificate;
use App\Models\MPFMTest;
use App\Models\TestVesselTest;
use App\Models\TVTestRequestWell;
use App\Services\WellTestComparison;
use App\Services\WellTestResults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WellTestResultsController extends Controller
{
    public function show(Request $r, TVTestRequestWell $well, WellTestResults $results)
    {
        $this->authorize('view', $well->request);
        $well->load(['oilString', 'request.oilField', 'request.tower', 'request.testVessel', 'testVesselTest']);

        return $this->workspace($r, $results, $well, $well->testVesselTest);
    }

    public function report(Request $r, TestVesselTest $tvTest, WellTestResults $results)
    {
        $this->authorize('view', $tvTest);
        if ($tvTest->requestWell) {
            return redirect()->route('well_testing.results', ['well' => $tvTest->requestWell->id] + $r->query());
        }
        $tvTest->load(['oilString', 'oilField', 'tower', 'testVessel']);

        return $this->workspace($r, $results, null, $tvTest);
    }

    public function compare(Request $r, TVTestRequestWell $well, WellTestResults $results)
    {
        abort_unless($this->canCompare($r), 403);

        return $this->show($r, $well, $results);
    }

    private function canCompare(Request $r): bool
    {
        return $r->user()->departmentCan('WELL_TESTING', 'compare') || $r->user()->hasAnyRole(config('well_testing.viewer_roles'));
    }

    private function workspace(Request $r, WellTestResults $results, ?TVTestRequestWell $well, ?TestVesselTest $report)
    {
        $canCompare = $this->canCompare($r);
        $d = $r->validate(['mpfm_id' => 'nullable|integer|min:1', 'units' => 'nullable|in:field,metric,metric_k', 'selection' => ['nullable', 'string', 'regex:/^(report|step|simulation):[1-9][0-9]*$/'], 'source' => 'nullable|in:report,step,simulation', 'source_id' => 'nullable|integer|min:1', 'reading_steps' => 'nullable|array|max:30', 'reading_steps.*' => ['string', 'max:30', 'regex:/^(unlinked|[1-9][0-9]*)$/'], 'reading_scope' => 'nullable|in:all,included,excluded']);
        if (! empty($d['mpfm_id'])) {
            abort_unless($canCompare, 403);
            $r->validate(['units' => 'required|in:field,metric,metric_k']);
        }
        $parent = $well?->request;
        $wellId = $well?->oil_string_id ?? $report?->oil_string_id;
        $testDate = $parent?->test_date ?? $report?->test_date;
        $action = $well ? route('well_testing.results', $well) : route('tv_tests.results', $report);
        $data = $results->sources($well, $report);
        $selected = null;
        if (! empty($d['selection'])) {
            [$kind,$id] = explode(':', $d['selection']);
            $selected = $results->selection($well, $report, $kind, (int) $id);
        } elseif (! empty($d['source'])) {
            $selected = $results->selection($well, $report, $d['source'], $d['source_id'] ?? null);
        } else {
            $selected = $data['reportSource'] ?? $data['stepSources']->first(fn ($s) => $s['quality']['included'] > 0) ?? $data['simSources']->first();
        }

        $mpfm = null;
        $normalized = null;
        $rawMpfm = null;
        $rows = null;
        $candidates = collect();
        if ($canCompare && $wellId) {
            $q = MPFMTest::where('oil_string_id', $wellId);
            $candidates = (clone $q)->select(['id', 'test_date', 'status', 'choke_size'])->orderByRaw("status='approved' desc")->latest('test_date')->latest('id')->limit(200)->get();
            if (! empty($d['mpfm_id'])) {
                $mpfm = (clone $q)->findOrFail($d['mpfm_id']);
                if (! $candidates->contains('id', $mpfm->id)) {
                    $candidates->prepend($mpfm);
                }
                abort_unless($selected, 422, 'Record readings or prepare a report before comparing.');
                if ($selected['kind'] === 'step') {
                    abort_unless($selected['quality']['included'] > 0, 422, 'This step has no included readings.');
                }
                $rawMpfm = $mpfm->only(array_keys(WellTestResults::METRICS));
                $normalized = app(WellTestComparison::class)->normalize($rawMpfm, $d['units']);
                $rows = $results->comparison($selected['values'], $normalized);
            }
        } elseif (! empty($d['mpfm_id'])) {
            abort(404);
        }

        $basis = $selected ? match ($selected['kind']) {
            'report' => $selected['label'].' · '.$selected['status'],'step' => 'Measured step #'.$selected['id'].' · '.$selected['choke'].'/64 inch · arithmetic mean',default => 'SIMULATED scenario #'.$selected['id'].' · '.$selected['choke'].'/64 inch · estimates only'
        } : null;
        $unitId = $parent?->test_vessel_id ?? $report?->test_vessel_id;
        $certificate = $unitId && $testDate ? EquipmentCertificate::where('test_vessel_id', $unitId)->whereDate('issued_on', '<=', $testDate)->whereDate('expires_on', '>=', $testDate)->latest('expires_on')->first() : null;
        $options = collect([$data['reportSource']])->filter()->concat($data['stepSources'])->concat($data['simSources']);
        if ($selected && ! $options->contains('key', $selected['key'])) {
            $options->prepend($selected);
        }
        $readings = null;
        $snapshots = null;
        if ($well) {
            $query = $well->readings()->with('user:id,name');
            $scope = $d['reading_scope'] ?? 'all';
            if ($scope !== 'all') {
                $query->where('excluded', $scope === 'excluded');
            }
            if (! empty($d['reading_steps'])) {
                $ids = array_filter($d['reading_steps'], fn ($v) => $v !== 'unlinked');
                $query->where(function ($q) use ($ids, $d) {
                    if ($ids) {
                        $q->whereIn('choke_step_id', $ids);
                    }if (in_array('unlinked', $d['reading_steps'])) {
                        $q->orWhereNull('choke_step_id');
                    }
                });
            }
            $readings = $query->latest('recorded_at')->latest('id')->paginate(25, ['*'], 'readings_page')->withQueryString()->fragment('readings');
            $snapshots = DB::table('well_test_comparison_snapshots')->where('tv_test_request_well_id', $well->id)->latest('id')->paginate(8, ['*'], 'snapshots_page')->withQueryString()->fragment('saved');
        }
        if ($r->isMethod('POST')) {
            abort_unless($well && $canCompare && $rows && $mpfm, 422, 'Choose both results and confirm the MPFM units first.');
            $confirmed = $r->validate(['conditions_note' => 'required|string|min:10|max:2000', 'conditions_confirmed' => 'accepted']);
            $snapshot = ['version' => 2, 'well_id' => $well->id, 'well_test_date' => $testDate->toDateString(), 'mpfm_id' => $mpfm->id, 'mpfm_date' => $mpfm->test_date->toDateString(), 'mpfm_status' => $mpfm->status, 'mpfm_updated_at' => $mpfm->updated_at?->toIso8601String(), 'source' => $selected['kind'], 'source_id' => $selected['id'], 'source_basis' => $basis, 'units' => $d['units'], 'conditions_note' => $confirmed['conditions_note'], 'source_values' => $selected['values'], 'mpfm_values' => $rawMpfm, 'mpfm_normalized' => $normalized, 'comparison' => $rows, 'source_quality' => $selected['quality'], 'screening_bands' => config('well_testing.results')];
            ksort($snapshot);
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
            DB::table('well_test_comparison_snapshots')->insert(['tv_test_request_well_id' => $well->id, 'user_id' => $r->user()->id, 'snapshot' => $json, 'sha256' => hash_hmac('sha256', $json, (string) config('app.key')), 'created_at' => now(), 'updated_at' => now()]);

            return redirect()->route('well_testing.results', ['well' => $well->id, 'selection' => $selected['key'], 'mpfm_id' => $mpfm->id, 'units' => $d['units']])->with('success', 'Comparison snapshot saved with units, conditions and source values.');
        }

        return view('well_testing.results',array_merge($data,compact('well','report','parent','testDate','action','canCompare','selected','options','candidates','mpfm','normalized','rawMpfm','rows','basis','certificate','readings','snapshots','results')));
    }
}
