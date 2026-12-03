<?php

namespace App\Console\Commands;

use App\Services\BackupEnvelope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class DatabaseBackup extends Command
{
    protected $signature = 'operations:backup {--verify= : Absolute encrypted backup path to verify} {--restore-demo= : New isolated MySQL database name ending in _restore_ followed by a number}';

    protected $description = 'Encrypted private database snapshot, verification and isolated restore drill';

    public function handle(BackupEnvelope $codec): int
    {
        $dir = storage_path('app/private/backups');
        File::ensureDirectoryExists($dir, 0700);
        $plain = $dir.'/working-'.bin2hex(random_bytes(12));
        $defaults = null;
        try {
            $connection = DB::connection();
            $driver = $connection->getDriverName();
            $config = $connection->getConfig();
            if ($driver === 'mysql') {
                $defaults = $dir.'/client-'.bin2hex(random_bytes(12)).'.cnf';
                $quote = fn ($v) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $v).'"';
                $lines = ['[client]'];
                foreach (['host', 'port', 'username' => 'user', 'password'] as $k => $v) {
                    $field = is_int($k) ? $v : $k;
                    $option = is_int($k) ? $v : $v;
                    if (isset($config[$field])) {
                        $lines[] = $option.'='.$quote($config[$field]);
                    }
                }file_put_contents($defaults, implode("\n", $lines)."\n");
                @chmod($defaults, 0600);
            }
            if ($verify = $this->option('verify')) {
                $codec->decrypt($verify, $plain);
                if ($restore = $this->option('restore-demo')) {
                    if ($driver !== 'mysql' || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,40}_restore_[0-9]+$/D', $restore) || $restore === $config['database']) {
                        throw new \RuntimeException('Restore drill requires a NEW isolated MySQL database ending _restore_<number>.');
                    }
                    if ($connection->select('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?', [$restore])) {
                        throw new \RuntimeException('Restore target already exists; nothing overwritten.');
                    }
                    $connection->statement('CREATE DATABASE '.chr(96).$restore.chr(96).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $p = new Process([config('backups.mysql'), '--defaults-extra-file='.$defaults, '--database='.$restore]);
                    $input = fopen($plain, 'rb');
                    try {
                        $p->setInput($input);
                        $p->setTimeout(900);
                        $p->run();
                        if (! $p->isSuccessful()) {
                            throw new \RuntimeException('Restore failed; isolated target retained for inspection.');
                        }
                    } finally {
                        fclose($input);
                    }
                    $tables = $connection->select('SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ?', [$restore]);
                    if ((int) $tables[0]->n === 0) {
                        throw new \RuntimeException('Restore produced no tables.');
                    }$this->info('Isolated restore verified: '.$restore.' ('.$tables[0]->n.' tables). Active database was not changed.');
                } else {
                    $this->info('Backup authentication and complete decryption verified.');
                }
            } else {
                if ($this->option('restore-demo')) {
                    throw new \RuntimeException('A verified backup path is required for a restore drill.');
                }
                if ($driver === 'mysql') {
                    $p = new Process([config('backups.mysqldump'), '--defaults-extra-file='.$defaults, '--single-transaction', '--quick', '--hex-blob', '--skip-lock-tables', '--result-file='.$plain, $config['database']]);
                    $p->setTimeout(900);
                    $p->run();
                    if (! $p->isSuccessful()) {
                        throw new \RuntimeException('Database export failed. Check the backup client and database permissions.');
                    }
                } elseif ($driver === 'sqlite') {
                    $connection->statement("VACUUM INTO '".str_replace("'", "''", $plain)."'");
                } else {
                    throw new \RuntimeException('Unsupported backup driver.');
                }
                $target = $dir.'/database-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.mpfmbak';
                $codec->encrypt($plain, $target);
                $verified = $plain.'.verified';
                $codec->decrypt($target, $verified);
                try {
                    if (! hash_equals(hash_file('sha256', $plain), hash_file('sha256', $verified))) {
                        throw new \RuntimeException('Backup round-trip verification failed.');
                    }
                } finally {
                    if (is_file($verified)) {
                        unlink($verified);
                    }
                }
                $this->info('Created and verified: '.$target);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if (is_file($plain)) {
                unlink($plain);
            }if ($defaults && is_file($defaults)) {
                unlink($defaults);
            }
        }
    }
}
