<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessLogImport;
use App\Models\LogImport;
use App\Services\ImportTaskAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LogImportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:create,App\\Models\\MPFMTest');
    }

    private function own(LogImport $import): void
    {
        abort_unless($import->user_id === auth()->id(), 403);
        abort_if($import->expires_at->isPast() && ! $import->well_test_id, 410, 'Upload expired.');
    }

    public function store(Request $r)
    {
        $data = $r->validate(['logfile' => 'required|file|max:10240', 'client' => 'required|string|max:255', 'field' => 'required|string|max:255', 'well' => 'required|string|max:255', 'operator' => 'required|string|max:255', 'test_date' => 'required|date', 'test_type' => 'nullable|string|max:255', 'wellhead_tower' => 'nullable|string|max:255', 'wellhead_string' => 'nullable|string|max:255', 'choke_size' => 'nullable|string|max:100', 'upstream_choke' => 'nullable|string|max:100', 'downstream_choke' => 'nullable|string|max:100', 'task_id' => 'nullable|exists:plan_tasks,id', 'new_task_id' => 'nullable|exists:tasks,id']);
        app(ImportTaskAccess::class)->check($r->user(), $data);
        $file = $r->file('logfile');
        abort_unless(in_array(strtolower($file->getClientOriginalExtension()), ['txt', 'log', 'vxlog', 'csv']), 422, 'Unsupported log extension.');
        $id = (string) Str::uuid();
        $path = $file->storeAs('temp', $id.'.'.strtolower($file->getClientOriginalExtension()), 'test_logs');
        unset($data['logfile']);
        $import = new LogImport(['user_id' => $r->user()->id, 'path' => $path, 'filename' => $file->getClientOriginalName(), 'sha256' => hash_file('sha256', Storage::disk('test_logs')->path($path)), 'metadata' => $data, 'expires_at' => now()->addDay()]);
        $import->id = $id;
        $import->save();
        $this->process($import);

        return redirect()->route('imports.show', $import->fresh());
    }

    /**
     * Parse the uploaded log. By default this happens right away, inside the request, so the preview appears without
     * any queue worker running (a database queue with no worker leaves the import "queued" forever, and the job sits on
     * the "imports" queue which a plain `queue:work` never reads). Set LOG_IMPORT_SYNC=false to use the queue instead
     * (then run: php artisan queue:work --queue=imports,default).
     */
    private function process(LogImport $import): void
    {
        if (! config('mpfm.import_sync', true)) {
            ProcessLogImport::dispatch($import->id);

            return;
        }
        @set_time_limit(180);
        try {
            ProcessLogImport::dispatchSync($import->id);
        } catch (\Throwable $e) {
            // The job's failed() hook has already marked the import as failed with a readable message; the page shows it.
            report($e);
        }
    }

    public function commit(Request $r)
    {
        $r->validate(['temp_file_path' => 'required|string|max:255']);
        $receipt = $r->session()->get('mpfm_uploads.'.hash('sha256', $r->input('temp_file_path')));
        abort_unless(is_array($receipt) && ! empty($receipt['import_id']), 403);

        return DB::transaction(function () use ($r, $receipt) {
            $import = LogImport::whereKey($receipt['import_id'])->lockForUpdate()->firstOrFail();
            $this->own($import);
            if ($import->well_test_id) {
                return redirect()->route('well_tests.show', $import->well_test_id);
            }
            abort_unless($import->status === 'completed', 409);
            abort_unless(hash_equals($import->sha256, hash_file('sha256', Storage::disk('test_logs')->path($import->path))), 409);
            app(ImportTaskAccess::class)->check($r->user(), $import->metadata);
            $r->merge(['task_id' => $import->metadata['task_id'] ?? null, 'new_task_id' => $import->metadata['new_task_id'] ?? null]);

            return app(VxLogController::class)->storeTest($r);
        }, 3);
    }

    public function show(LogImport $import)
    {
        $this->own($import);

        return view('imports.show', compact('import'));
    }

    public function status(LogImport $import)
    {
        $this->own($import);
        // Safety net: queue mode with no worker (or a dead one). After 20 seconds, do the work here instead of waiting forever.
        if ($import->status === 'queued' && $import->created_at->diffInSeconds(now()) > 20) {
            @set_time_limit(180);
            try {
                ProcessLogImport::dispatchSync($import->id);
            } catch (\Throwable $e) {
                report($e);
            }
            $import->refresh();
        }

        return response()->json(['status' => $import->status, 'error' => $import->error, 'preview_url' => $import->status === 'completed' ? route('imports.preview', $import) : null])->header('Cache-Control', 'no-store, private');
    }

    public function retry(LogImport $import)
    {
        $this->own($import);
        abort_unless($import->status === 'failed', 409);
        $import->update(['status' => 'queued', 'error' => null]);
        $this->process($import);

        return back();
    }

    public function preview(Request $r, LogImport $import)
    {
        $this->own($import);
        abort_unless($import->status === 'completed' && $import->result_path, 409);
        if ($import->well_test_id) {
            return redirect()->route('well_tests.show', $import->well_test_id);
        }
        $disk = Storage::disk('test_logs');
        $data = json_decode($disk->get($import->result_path), true, 512, JSON_THROW_ON_ERROR);
        foreach (['start_time', 'end_time'] as $key) {
            if (! empty($data['summary'][$key])) {
                $data['summary'][$key] = Carbon::parse($data['summary'][$key]);
            }
        }
        $r->session()->put('mpfm_uploads.'.hash('sha256', $import->path), ['path' => $import->path, 'user_id' => $r->user()->id, 'expires_at' => $import->expires_at->timestamp, 'import_id' => $import->id]);
        $data['parsed_data']['test_data']['rows'] = array_slice($data['parsed_data']['test_data']['rows'], 0, 1000);
        $data['raw_log_content'] = mb_substr($disk->get($import->path), 0, 100000);
        $data['import'] = $import;

        return view('logs.results', $data);
    }
}
