<?php

namespace App\Domains\WellTesting\Http;

use App\Domains\WellTesting\Services\LiveTestWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTVReadingsRequest;
use App\Models\TVTestRequest;
use App\Models\TVTestRequestWell;
use App\Services\OperationsAccess;
use App\Services\WellTestReadingService;
use Illuminate\Http\Request;

class TVTestReadingController extends Controller
{
    public function show(TVTestRequest $tvTestRequest)
    {
        $this->authorize('view', $tvTestRequest);
        $tvTestRequest->load(['testVessel', 'oilField', 'tower', 'wells.oilString', 'wells.chokeSteps']);

        $selectedWell = request()->filled('well') ? $tvTestRequest->wells->firstWhere('id', (int) request('well')) : $tvTestRequest->wells->first();
        abort_unless($selectedWell, 404);
        $workspace = app(LiveTestWorkspace::class)->data($selectedWell, auth()->user());

        return view('tv_test_requests.live', compact('tvTestRequest', 'selectedWell', 'workspace'));
    }

    public function feed(Request $request, TVTestRequest $tvTestRequest)
    {
        $this->authorize('view', $tvTestRequest);
        $data = $request->validate(['after' => 'nullable|integer|min:0', 'before' => 'nullable|integer|min:1', 'well' => 'nullable|integer|min:1']);
        abort_if(isset($data['after'], $data['before']), 422);
        $selectedWell = isset($data['well']) ? $tvTestRequest->wells()->findOrFail($data['well']) : $tvTestRequest->wells()->first();
        $query = $tvTestRequest->readings()->with(['user:id,name', 'well.oilString:id,name']);
        $incremental = isset($data['after']);
        if ($incremental) {
            $query->where('id', '>', $data['after'])->orderBy('id');
        } else {
            $query->when(isset($data['before']), fn ($q) => $q->where('id', '<', $data['before']))->orderByDesc('id');
        }
        $rows = $query->limit(201)->get();
        $more = $rows->count() > 200;
        $rows = $rows->take(200);
        if (! $incremental) {
            $rows = $rows->reverse();
        }

        return response()->json([
            'workspace' => $selectedWell ? app(LiveTestWorkspace::class)->data($selectedWell, $request->user()) : null,
            'readings' => $rows->map(fn ($r) => [
                'id' => $r->id, 'well_id' => $r->tv_test_request_well_id, 'well' => $r->well?->oilString?->name ?? 'Archived well',
                'operator' => $r->user?->name ?? 'Unknown', 'recorded_at' => $r->recorded_at->timezone(config('well_testing.timezone'))->format('Y-m-d H:i:s'),
                'saved_at' => $r->created_at->toIso8601String(), 'source' => $r->source, 'excluded' => $r->excluded, 'quality_reason' => $r->quality_reason,
                'oil_rate' => $r->oil_rate, 'gas_rate' => $r->gas_rate, 'water_cut' => $r->water_cut,
                'pressure' => $r->pressure, 'temperature' => $r->temperature, 'gor' => $r->gor, 'notes' => $r->notes, 'api_gravity' => $r->api_gravity, 'bsw' => $r->bsw, 'gas_sg' => $r->gas_sg, 'water_sg' => $r->water_sg, 'choke_step_id' => $r->choke_step_id,
            ])->values(),
            'cursor' => $rows->max('id') ?? ($data['after'] ?? 0),
            'has_more' => $more, 'total' => $tvTestRequest->readings()->count(),
            'status' => $tvTestRequest->status, 'server_time' => now()->toIso8601String(),
            'wells' => $tvTestRequest->wells()->withCount('readings')->get()->map(fn ($w) => ['id' => $w->id, 'status' => $w->status, 'count' => $w->readings_count, 'can_record' => app(OperationsAccess::class)->execute($request->user(), $w)]),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(StoreTVReadingsRequest $request, TVTestRequest $tvTestRequest, TVTestRequestWell $well, WellTestReadingService $service)
    {
        abort_unless(app(OperationsAccess::class)->execute($request->user(), $well), 403);
        $result = $service->save($tvTestRequest, $well, $request->user()->id, $request->validated());

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }
}
