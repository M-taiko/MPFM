<?php

namespace App\Domains\WellTesting\Http;

use App\Http\Controllers\Controller;
use App\Models\TVTestRequestWell;
use App\Services\WellTestResults;
use Illuminate\Http\Request;

/** Compatibility entry point for bookmarked comparisons and snapshot submissions. */
class WellTestComparisonController extends Controller
{
    public function show(Request $request, TVTestRequestWell $well)
    {
        return app(WellTestResultsController::class)->compare($request, $well, app(WellTestResults::class));
    }
}
