<?php

namespace App\Http\Controllers;

use App\Models\MPFMTest;
use App\Models\TVTestRequestWell;
use App\Services\WellTestComparison;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WellTestComparisonController extends Controller
{
    public function show(Request $r, TVTestRequestWell $well, WellTestComparison $service)
    {
        $this->authorize('view', $well->request);
        abort_unless($r->user()->departmentCan('WELL_TESTING', 'compare') || $r->user()->hasAnyRole(config('well_testing.viewer_roles')), 403);
        $well->load(['testVesselTest', 'oilString', 'chokeSteps.readings', 'simulations']);
        $candidates = MPFMTest::where('oil_string_id', $well->oil_string_id)->orderByRaw("status = 'approved' desc")->orderByDesc('test_date')->limit(200)->get();
        $rows = null;
        $source = null;
        $mpfm = null;
        $basis = null;
        if ($r->filled('mpfm_id')) {
            $d = $r->validate(['mpfm_id' => 'required|integer', 'units' => 'required|in:field,metric,metric_k', 'source' => 'required|in:report,step,simulation', 'source_id' => 'nullable|integer']);
            $mpfm = MPFMTest::where('oil_string_id', $well->oil_string_id)->findOrFail($d['mpfm_id']);
            $source = [];
            if ($d['source'] === 'report') {
                $report = $well->testVesselTest;
                abort_unless($report, 422, 'Prepare the final report first.');
                $source = $report->only(['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor', 'api_gravity', 'bsw', 'gas_sg', 'water_sg']);
                $basis = 'Final report #'.$report->id.' · '.$report->status;
            } elseif ($d['source'] === 'step') {
                $step = $well->chokeSteps()->with(['readings' => fn ($q) => $q->where('excluded', false)])->findOrFail($d['source_id'] ?? 0);
                abort_if($step->readings->isEmpty(), 422, 'This step has no readings.');
                foreach (['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor', 'api_gravity', 'bsw', 'gas_sg', 'water_sg'] as $k) {
                    $source[$k] = $step->readings->avg($k);
                }$basis = 'Measured step #'.$step->id.' · '.$step->choke_64ths.'/64 inch · arithmetic mean';
            } else {
                $scenario = $well->simulations()->findOrFail($d['source_id'] ?? 0);
                $source = $scenario->results['estimates'];
                $basis = 'SIMULATED scenario #'.$scenario->id.' · '.$scenario->results['target_64ths'].'/64 inch · estimates only';
            }
            $values = $mpfm->only(['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor', 'bsw']);
            $rows = $service->compare($source, $service->normalize($values, $d['units']));
        }

        if ($r->isMethod('POST')) {
            abort_unless($rows && $mpfm, 422, 'Choose both reports first.');
            $confirmed = $r->validate(['conditions_note' => 'required|string|min:10|max:2000', 'conditions_confirmed' => 'accepted']);
            $snapshot = ['well_id' => $well->id, 'well_test_date' => $well->request->test_date->toDateString(), 'mpfm_id' => $mpfm->id, 'mpfm_date' => $mpfm->test_date->toDateString(), 'mpfm_status' => $mpfm->status, 'mpfm_updated_at' => $mpfm->updated_at?->toIso8601String(), 'source' => $d['source'], 'source_id' => $d['source_id'] ?? $well->test_vessel_test_id, 'source_basis' => $basis, 'units' => $d['units'], 'conditions_note' => $confirmed['conditions_note'], 'source_values' => $source, 'mpfm_values' => $values, 'comparison' => $rows];
            ksort($snapshot);
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
            DB::table('well_test_comparison_snapshots')->insert(['tv_test_request_well_id' => $well->id, 'user_id' => $r->user()->id, 'snapshot' => $json, 'sha256' => hash_hmac('sha256', $json, (string) config('app.key')), 'created_at' => now(), 'updated_at' => now()]);

            return redirect()->route('well_testing.compare', $well)->with('success', 'Comparison snapshot saved with units, conditions and source values.');
        }
        $snapshots = DB::table('well_test_comparison_snapshots')->where('tv_test_request_well_id', $well->id)->latest('id')->paginate(10);

        return view('well_testing.compare', compact('well', 'candidates', 'rows', 'mpfm', 'basis', 'snapshots'));
    }
}
