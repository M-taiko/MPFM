<?php

namespace App\Domains\WellTesting\Http;

use App\Http\Controllers\Controller;
use App\Models\TVChokeStep;
use App\Models\TVTestRequestWell;
use App\Services\ChokeSimulation;
use App\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChokeController extends Controller
{
    public function store(Request $r, TVTestRequestWell $well, OperationsAccess $access)
    {
        $this->authorize('view', $well->request);
        abort_unless($access->execute($r->user(), $well), 403);
        $d = $r->validate(['label' => 'required|string|max:120', 'choke_64ths' => 'required|numeric|gt:0|max:256', 'started_at' => 'required|date_format:Y-m-d\TH:i', 'notes' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($r, $well, $d, $access) {
            $parent = $well->request()->lockForUpdate()->firstOrFail();
            $locked = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($parent->status, ['open', 'in_progress']) && in_array($locked->status, ['pending', 'in_progress', 'rejected']), 422);
            if ($locked->chokeSteps()->whereNull('ended_at')->exists()) {
                throw ValidationException::withMessages(['choke' => 'Finish the active choke step first.']);
            }
            $d['started_at'] = Carbon::createFromFormat('Y-m-d\TH:i', $d['started_at'], config('well_testing.timezone'))->utc();
            $last = $locked->chokeSteps()->whereNotNull('ended_at')->max('ended_at');
            if ($last && $d['started_at']->lt(Carbon::parse($last))) {
                throw ValidationException::withMessages(['started_at' => 'Choke steps must not overlap.']);
            }
            $step = $locked->chokeSteps()->create($d + ['user_id' => $r->user()->id]);
            $access->audit($r->user(), 'choke.started', 'well_test', $well->id, ['step_id' => $step->id, 'choke_64ths' => $step->choke_64ths]);
        });

        if ($r->expectsJson()) {
            return response()->json(['message' => 'Choke step opened. Select it for the next readings.']);
        }

        return back()->with('success', 'Choke step opened. Select it when saving readings.');
    }

    public function finish(Request $r, TVTestRequestWell $well, TVChokeStep $step, OperationsAccess $access)
    {
        $this->authorize('view', $well->request);
        abort_unless($access->execute($r->user(), $well), 403);
        abort_unless($step->tv_test_request_well_id == $well->id, 404);
        $d = $r->validate(['ended_at' => 'required|date_format:Y-m-d\TH:i']);
        DB::transaction(function () use ($r, $well, $step, $d, $access) {
            $well->request()->lockForUpdate()->firstOrFail();
            $lockedWell = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedWell->request->status, ['open', 'in_progress']) && in_array($lockedWell->status, ['pending', 'in_progress', 'rejected']), 422, 'This test is closed or under review.');
            $locked = TVChokeStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->ended_at, 422);
            $end = Carbon::createFromFormat('Y-m-d\TH:i', $d['ended_at'], config('well_testing.timezone'))->utc();
            $latest = $locked->readings()->max('recorded_at');
            if ($end->lt($locked->started_at) || ($latest && $end->lt(Carbon::parse($latest)))) {
                throw ValidationException::withMessages(['ended_at' => 'End must be at or after the start and all recorded readings.']);
            }$locked->update(['ended_at' => $end]);
            $access->audit($r->user(), 'choke.finished', 'well_test', $well->id, ['step_id' => $step->id]);
        });

        if ($r->expectsJson()) {
            return response()->json(['message' => 'Choke step finished.']);
        }

        return back()->with('success', 'Choke step finished.');
    }

    public function simulate(Request $r, TVTestRequestWell $well, OperationsAccess $access, ChokeSimulation $calculator)
    {
        $this->authorize('view', $well->request);
        abort_unless($access->execute($r->user(), $well, 'simulate'), 403);
        $d = $r->validate(['target' => 'required|numeric|gt:0|max:256']);
        $points = $well->chokeSteps()->whereNotNull('ended_at')->with(['readings' => fn ($q) => $q->where('excluded', false)])->get()->filter(fn ($step) => $step->readings->isNotEmpty())->groupBy(fn ($s) => (string) $s->choke_64ths)->map(function ($steps, $choke) {
            $rows = $steps->flatMap->readings;
            $p = ['choke_64ths' => (float) $choke, 'step_ids' => $steps->pluck('id')->all(), 'reading_ids' => $rows->pluck('id')->all()];
            foreach (['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature'] as $key) {
                $p[$key] = $rows->avg($key);
            }

            return $p;
        })->values()->all();
        $result = $calculator->calculate($points, (float) $d['target']);
        DB::transaction(function () use ($well, $r, $d, $result, $points, $access) {
            $parent = $well->request()->lockForUpdate()->firstOrFail();
            $locked = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            abort_unless($access->execute($r->user(), $locked, 'simulate'), 403);
            abort_unless(in_array($parent->status, ['open', 'in_progress']) && in_array($locked->status, ['pending', 'in_progress', 'rejected']), 422, 'This test is closed or under review.');
            $s = $well->simulations()->create(['user_id' => $r->user()->id, 'model' => 'measured_interpolation_v1', 'inputs' => ['target' => $d['target'], 'points' => $points, 'units' => ['choke' => '1/64 inch', 'oil' => 'B/D', 'gas' => 'MMscf/d', 'pressure' => 'psia', 'temperature' => 'F']], 'results' => $result]);
            $access->audit($r->user(), 'simulation.saved', 'well_test', $well->id, ['simulation_id' => $s->id]);
        });

        if ($r->expectsJson()) {
            return response()->json(['message' => 'Simulation saved separately from measured readings.']);
        }

        return back()->with('success', 'Scenario calculated and saved separately from measured readings.');
    }
}
