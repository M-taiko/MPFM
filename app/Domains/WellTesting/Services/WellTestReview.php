<?php

namespace App\Domains\WellTesting\Services;

use App\Models\TestVesselTest;
use App\Models\TVTestRequest;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Services\OperationsAccess;
use App\Services\ReportHistory;
use Illuminate\Support\Facades\DB;

class WellTestReview
{
    public function review(User $actor, TestVesselTest $test, string $decision, ?string $notes = null): void
    {
        abort_unless($actor->supervises('WELL_TESTING') || $actor->hasRole(['admin', 'job_officer', 'surveillance_supervisor']), 403);
        DB::transaction(function () use ($actor, $test, $decision, $notes) {
            $well = $test->requestWell;
            $parent = $well?->request;
            if ($parent) {
                $parent = TVTestRequest::whereKey($parent->id)->lockForUpdate()->firstOrFail();
            }
            if ($well) {
                $well = TVTestRequestWell::whereKey($well->id)->lockForUpdate()->firstOrFail();
            }
            $locked = TestVesselTest::whereKey($test->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->can('view', $locked), 403);
            abort_if($locked->user_id === $actor->id, 403, 'An independent reviewer must review this report.');
            abort_unless($locked->status === 'submitted', 422, 'Only submitted reports can be reviewed.');
            $locked->update(['status' => $decision, 'reviewed_by_user_id' => $actor->id, 'reviewed_at' => now(), 'review_notes' => $notes]);
            app(ReportHistory::class)->capture($locked, $actor, $decision, $notes);
            if ($well) {
                $well->update(['status' => $decision]);
                if ($parent && ! $parent->wells()->where('status', '!=', 'approved')->exists()) {
                    $parent->update(['status' => 'completed']);
                }
                app(OperationsAccess::class)->audit($actor, 'report.'.$decision, 'well_test', $well->id, ['report_id' => $locked->id, 'notes' => $notes]);
            }
        });
    }
}
