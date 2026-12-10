<?php

namespace App\Domains\WellTesting\Http;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTVTestRequestRequest;
use App\Models\TestVesselTest;
use App\Models\TVTestRequest;
use App\Models\TVTestRequestWell;
use App\Services\DataTable\TVTestRequestDataTableService;
use App\Services\OperationsAccess;
use App\Services\WellTestReview;
use Illuminate\Http\Request;

class TVTestRequestController extends Controller
{
    protected $dataTableService;

    public function __construct(TVTestRequestDataTableService $dataTableService)
    {
        $this->dataTableService = $dataTableService;
        $this->authorizeResource(TVTestRequest::class, 'tvTestRequest');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return redirect()->route('well_testing.index', $request->query());
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return redirect()->route('well_testing.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTVTestRequestRequest $request)
    {
        $request->merge(['oil_string_id' => $request->input('oil_string_ids.0')]);

        return app(WellTestingController::class)->store($request, app(OperationsAccess::class));
    }

    /**
     * Display the specified resource.
     */
    public function show(TVTestRequest $tvTestRequest)
    {
        $tvTestRequest->load([
            'wells' => fn ($q) => $q->withCount('readings'),
            'wells.startedBy',
            'wells.oilString',
            'wells.testVesselTest.reviewedBy',
            'testVessel',
            'tower',
            'oilField',
            'requestedBy',
        ]);

        return view('tv_test_requests.show', compact('tvTestRequest'));
    }

    /**
     * Start a test for a specific well in the request
     */
    public function startTest(TVTestRequest $tvTestRequest, TVTestRequestWell $well)
    {
        // Verify the well belongs to this request
        if ($well->tv_test_request_id !== $tvTestRequest->id) {
            abort(404);
        }

        // Authorize: mpfm_operator or admin
        $this->authorize('startTest', $tvTestRequest);

        return redirect()->route('tv_test_requests.live', ['tvTestRequest' => $tvTestRequest->id, 'well' => $well->id]);
    }

    /**
     * Approve a well testing test
     */
    public function approveTest(TestVesselTest $tvTest)
    {
        app(WellTestReview::class)->review(auth()->user(), $tvTest, 'approved');

        if(request()->expectsJson()) return response()->json(['message'=>'Report approved.']);
        return back()->with('success', 'Report approved.');
    }

    /**
     * Reject a well testing test
     */
    public function rejectTest(TestVesselTest $tvTest, Request $request)
    {
        $data = $request->validate(['review_notes' => 'required|string|max:1000']);
        app(WellTestReview::class)->review(auth()->user(), $tvTest, 'rejected', $data['review_notes']);

        if(request()->expectsJson()) return response()->json(['message'=>'Report returned for revision.']);
        return back()->with('success', 'Report returned for revision.');
    }
}
