<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;

class BackupEnvelope
{
    public function encrypt(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'xb');
        if (! $in || ! $out) {
            throw new \RuntimeException('Cannot open backup streams.');
        }
        $chain = hash_hmac('sha256', 'MPFM-BACKUP-1', (string) config('app.key'));
        $i = 0;
        try {
            fwrite($out, "MPFM-BACKUP-1\n");
            while (! feof($in)) {
                $raw = fread($in, 1048576);
                if ($raw === '') {
                    break;
                }$line = Crypt::encryptString($raw);
                $chain = hash_hmac('sha256', $chain.':'.$i++.':'.$line, (string) config('app.key'));
                fwrite($out, $line."\n");
            }fwrite($out, 'END:'.$i.':'.$chain."\n");
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decrypt(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'xb');
        if (! $in || ! $out) {
            throw new \RuntimeException('Cannot open backup streams.');
        }$valid = false;
        try {
            if (fgets($in) !== "MPFM-BACKUP-1\n") {
                throw new \RuntimeException('Unknown backup format.');
            }
            $keys = array_merge([(string) config('app.key')], config('app.previous_keys', []));
            $chains = [];
            foreach ($keys as $key) {
                $chains[] = hash_hmac('sha256', 'MPFM-BACKUP-1', $key);
            }$i = 0;
            while (($line = fgets($in, 2097152)) !== false) {
                $line = rtrim($line, "\r\n");
                if (str_starts_with($line, 'END:')) {
                    $parts = explode(':', $line);
                    if (count($parts) !== 3 || (string) $i !== $parts[1] || fgetc($in) !== false) {
                        break;
                    }foreach ($chains as $chain) {
                        if (hash_equals($chain, $parts[2])) {
                            $valid = true;
                        }
                    }break;
                }
                foreach ($keys as $n => $key) {
                    $chains[$n] = hash_hmac('sha256', $chains[$n].':'.$i.':'.$line, $key);
                }$i++;
                fwrite($out, Crypt::decryptString($line));
            }
            if (! $valid) {
                throw new \RuntimeException('Backup is incomplete, reordered or modified.');
            }
        } finally {
            fclose($in);
            fclose($out);
            if (! $valid && is_file($target)) {
                unlink($target);
            }
        }
    }
}
