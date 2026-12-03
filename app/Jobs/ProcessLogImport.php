<?php

namespace App\Jobs;

use App\Models\LogImport;
use App\Services\MPFMParsingService;
use App\Services\StoredLogPreview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Storage;

class ProcessLogImport implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public $timeout = 120;

    public function __construct(public string $importId)
    {
        $this->onQueue('imports');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('log-import:'.$this->importId))->expireAfter(180)->releaseAfter(10)];
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(MPFMParsingService $parser, StoredLogPreview $preview): void
    {
        $import = LogImport::findOrFail($this->importId);
        if ($import->status === 'completed' || $import->status === 'expired' || $import->expires_at->isPast() || $import->well_test_id) {
            return;
        }
        $import->update(['status' => 'processing', 'error' => null]);
        $disk = Storage::disk('test_logs');
        if (! hash_equals($import->sha256, hash_file('sha256', $disk->path($import->path)))) {
            throw new \RuntimeException('Stored upload integrity check failed.');
        }
        $content = $disk->get($import->path);
        $encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true) ?: 'UTF-8';
        $content = mb_convert_encoding($content, 'UTF-8', $encoding);
        $parsed = $parser->parseDynamicLog(explode("\n", $content), ['rows' => 50000, 'columns' => 256, 'cells' => 500000]);
        $count = count($parsed['test_data']['rows'] ?? []);
        if ($count < 1 || $count > 50000) {
            throw new \RuntimeException('Log requires between 1 and 50,000 measurement rows.');
        }
        $data = $preview->build($parsed, new Request($import->metadata));
        $data += ['temp_file_path' => $import->path, 'filename' => $import->filename, 'task_id' => $import->metadata['task_id'] ?? null, 'new_task_id' => $import->metadata['new_task_id'] ?? null];
        $result = 'import-results/'.$import->id.'.json';
        $disk->put($result, json_encode($data, JSON_THROW_ON_ERROR));
        $import->update(['status' => 'completed', 'result_path' => $result]);
    }

    public function failed(?\Throwable $error): void
    {
        LogImport::whereKey($this->importId)->whereNull('well_test_id')->update(['status' => 'failed', 'error' => 'This log could not be processed. Check the file format and retry.']);
        report($error);
    }
}
