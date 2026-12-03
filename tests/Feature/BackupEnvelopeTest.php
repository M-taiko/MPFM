<?php

namespace Tests\Feature;

use App\Services\BackupEnvelope;
use Tests\TestCase;

class BackupEnvelopeTest extends TestCase
{
    public function test_large_backup_round_trip_and_truncation_detection(): void
    {
        $root = sys_get_temp_dir().'/mpfm-backup-'.bin2hex(random_bytes(8));
        mkdir($root);
        $raw = random_bytes(2200000);
        file_put_contents($root.'/source', $raw);
        $codec = app(BackupEnvelope::class);
        try {
            $codec->encrypt($root.'/source', $root.'/encrypted');
            $codec->decrypt($root.'/encrypted', $root.'/decoded');
            $this->assertSame(hash('sha256', $raw), hash_file('sha256', $root.'/decoded'));
            $lines = file($root.'/encrypted');
            array_pop($lines);
            file_put_contents($root.'/truncated', implode('', $lines));
            try {
                $codec->decrypt($root.'/truncated', $root.'/invalid');
                $this->fail('Truncated backup accepted.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('incomplete', $e->getMessage());
                $this->assertFileDoesNotExist($root.'/invalid');
            }
            $lines = file($root.'/encrypted');
            [$lines[1],$lines[2]] = [$lines[2], $lines[1]];
            file_put_contents($root.'/reordered', implode('', $lines));
            try {
                $codec->decrypt($root.'/reordered', $root.'/invalid');
                $this->fail('Reordered chunks accepted.');
            } catch (\RuntimeException $e) {
                $this->assertFileDoesNotExist($root.'/invalid');
            }
        } finally {
            foreach (glob($root.'/*') as $file) {
                unlink($file);
            }rmdir($root);
        }
    }
}
