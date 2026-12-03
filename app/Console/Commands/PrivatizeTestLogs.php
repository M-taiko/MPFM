<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeTestLogs extends Command
{
    protected $signature = 'logs:privatize';

    protected $description = 'Move historic operational logs outside public storage, verifying each file before removing the public copy';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('test_logs');
        $count = 0;
        foreach (['temp', 'logs', 'mpfm_logs', 'well_test_logs', 'logfiles', 'uploads/task_logs'] as $prefix) {
            foreach ($public->allFiles($prefix) as $path) {
                $stream = $public->readStream($path);
                try {
                    $private->put($path, $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                if (! hash_equals(hash_file('sha256', $public->path($path)), hash_file('sha256', $private->path($path)))) {
                    $this->error('Verification failed; public original preserved.');

                    return self::FAILURE;
                }
                $public->delete($path);
                $count++;
            }
        }
        $this->info('Privatized '.$count.' log files.');

        return self::SUCCESS;
    }
}
