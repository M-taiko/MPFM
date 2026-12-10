<?php

namespace App\Domains\MPFM\Services;

use App\Models\MPFMTest;
use App\Models\User;
use App\Services\OperationsAccess;
use App\Services\ReportHistory;
use Illuminate\Support\Facades\DB;

class MPFMReview
{
    public function decide(User $actor, MPFMTest $test, string $decision, ?string $notes = null): void
    {
        DB::transaction(function () use ($actor, $test, $decision, $notes) {
            $locked = MPFMTest::whereKey($test->id)->lockForUpdate()->firstOrFail();
            abort_if($actor->id === $locked->user_id, 403, 'Independent review is required.');
            $department = $actor->isStrictAdmin() || $actor->supervises('MPFM');
            $surveillance = $actor->isStrictAdmin() || $actor->hasRole(['surveillance_supervisor', 'hq_supervisor']);
            $final = $actor->isStrictAdmin() || $actor->hasRole('job_officer');
            $rules = ['approved_by_department' => [$department, ['submitted']], 'approved_by_surveillance' => [$surveillance, ['approved_by_department']], 'approved' => [$final, ['approved_by_surveillance']], 'rejected' => [$department || $surveillance || $final, ['submitted', 'approved_by_department', 'approved_by_surveillance']]];
            abort_unless(isset($rules[$decision]) && $rules[$decision][0], 403);
            abort_unless(in_array($locked->status, $rules[$decision][1], true), 409, 'This report is not at the required review stage.');
            abort_if($decision === 'rejected' && trim((string) $notes) === '', 422, 'A rejection reason is required.');
            $changes = ['status' => $decision, 'supervisor_remarks' => $notes];
            if ($decision === 'approved_by_department') {
                $changes += ['department_supervisor_id' => $actor->id, 'approved_by_department_at' => now()];
            }
            if ($decision === 'approved_by_surveillance') {
                $changes += ['surveillance_supervisor_id' => $actor->id, 'approved_by_surveillance_at' => now()];
            }
            $locked->update($changes);
            app(ReportHistory::class)->capture($locked, $actor, $decision, $notes);
            app(OperationsAccess::class)->audit($actor, 'mpfm.'.$decision, 'mpfm_test', $locked->id, ['notes' => $notes]);
        }, 3);
    }
}
