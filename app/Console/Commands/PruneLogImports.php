<?php

namespace App\Console\Commands;

use App\Models\LogImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneLogImports extends Command
{
    protected $signature = 'imports:prune';

    protected $description = 'Remove expired temporary import files while retaining report records and source copies';

    public function handle(): int
    {
        $count = 0;
        LogImport::whereIn('status', ['completed', 'failed'])->where('expires_at', '<', now())->chunkById(100, function ($imports) use (&$count) {
            foreach ($imports as $import) {
                foreach (array_filter([$import->path, $import->result_path]) as $path) {
                    Storage::disk('test_logs')->delete($path);
                }$import->update(['status' => 'expired']);
                $count++;
            }
        });
        $this->info('Expired '.$count.' import workspaces. Saved report files were preserved.');

        return self::SUCCESS;
    }
}
