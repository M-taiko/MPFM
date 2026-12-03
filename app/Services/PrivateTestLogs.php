<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class PrivateTestLogs
{
    public function path(string $path): string
    {
        abort_if($path === '' || str_contains($path, '..') || str_contains($path, ':') || str_starts_with($path, '/') || str_contains($path, '\\') || str_contains($path, "\0"), 404);
        abort_unless(Storage::disk('test_logs')->exists($path), 404);

        return Storage::disk('test_logs')->path($path);
    }
}
