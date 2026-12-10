<?php

namespace App\Domains\WellTesting\Http;

use App\Http\Controllers\Controller;
use App\Models\TVTestReading;
use App\Models\TVTestRequestWell;
use App\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReadingQualityController extends Controller
{
    public function update(Request $r, TVTestRequestWell $well, TVTestReading $reading, OperationsAccess $access)
    {
        $this->authorize('view', $well->request);
        abort_unless($access->execute($r->user(), $well, 'prepare_report'), 403);
        abort_unless($reading->tv_test_request_well_id == $well->id, 404);
        $d = $r->validate(['excluded' => 'required|boolean', 'reason' => 'required|string|min:5|max:1000']);
        DB::transaction(function () use ($r, $well, $reading, $access, $d) {
            $well->request()->lockForUpdate()->firstOrFail();
            $locked = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['pending', 'in_progress', 'rejected']), 409, 'Reopen the report before changing reading quality.');
            $row = TVTestReading::whereKey($reading->id)->lockForUpdate()->firstOrFail();
            $before = $row->only(['excluded', 'quality_reason']);
            $row->update(['excluded' => (bool) $d['excluded'], 'quality_reason' => $d['reason'], 'quality_user_id' => $r->user()->id, 'quality_updated_at' => now()]);
            $access->audit($r->user(), 'reading.quality', 'well_test', $well->id, ['reading_id' => $row->id, 'before' => $before, 'after' => $row->only(['excluded', 'quality_reason'])]);
        });

        return back()->with('success', 'Reading quality recorded. Raw measurements are preserved.');
    }
}
