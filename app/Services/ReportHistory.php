<?php

namespace App\Services;

use App\Models\MPFMTest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ReportHistory
{
    public function verify(object $revision): bool
    {
        $snapshot = json_decode($revision->snapshot, true, 512, JSON_THROW_ON_ERROR);
        ksort($snapshot);
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        foreach (array_merge([(string) config('app.key')], config('app.previous_keys', [])) as $key) {
            if (hash_equals($revision->sha256, hash_hmac('sha256', $json, $key))) {
                return true;
            }
        }

        return false;
    }

    public function capture(Model $report, User $actor, string $decision, ?string $reason = null): void
    {
        $type = $report instanceof MPFMTest ? 'mpfm' : 'well_test';
        $snapshot = $report->getAttributes();
        foreach (['raw_log_data', 'test_data'] as $large) {
            if (isset($snapshot[$large])) {
                $snapshot[$large.'_sha256'] = hash('sha256', (string) $snapshot[$large]);
                unset($snapshot[$large]);
            }
        }
        ksort($snapshot);
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        $revision = 1 + (int) DB::table('report_revisions')->where('report_type', $type)->where('report_id', $report->id)->max('revision');
        DB::table('report_revisions')->insert(['report_type' => $type, 'report_id' => $report->id, 'user_id' => $actor->id, 'revision' => $revision, 'decision' => $decision, 'reason' => $reason, 'snapshot' => $json, 'sha256' => hash_hmac('sha256', $json, (string) config('app.key')), 'created_at' => now(), 'updated_at' => now()]);
    }
}
