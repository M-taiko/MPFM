<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OperationsHealthController extends Controller
{
    public function __invoke()
    {
        abort_unless(auth()->user()?->isStrictAdmin(), 403);
        $data = ['database' => false, 'queue_pending' => null, 'queue_failed' => null, 'imports_stuck' => null, 'scheduler_last_seen' => Cache::get('operations.scheduler_heartbeat'), 'php' => PHP_VERSION];
        try {
            $data['database'] = DB::select('SELECT 1') !== [];
            $data['queue_pending'] = DB::table('jobs')->count();
            $data['queue_failed'] = DB::table('failed_jobs')->count();
            $data['imports_stuck'] = DB::table('log_imports')->whereIn('status', ['queued', 'processing'])->where('updated_at', '<', now()->subMinutes(10))->count();
        } catch (\Throwable $e) {
            report($e);
        }

        return view('operations-centre.health', compact('data'));
    }
}
