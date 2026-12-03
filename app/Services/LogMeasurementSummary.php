<?php

namespace App\Services;

/** Explicit log units only: never infer multiphase fractions from incompatible volumes. */
class LogMeasurementSummary
{
    public function fromRows(array $rows, array $columns): array
    {
        $values = [];
        $full = [];
        $flags = [];
        $flagCounts = [];
        foreach ($columns as $column) {
            $mapped = $this->column($column);
            $sum = 0;
            $count = 0;
            foreach ($rows as $rowIndex => $row) {
                $raw = $row[$column] ?? null;
                if (! is_numeric($raw) || ! is_finite((float) $raw)) {
                    continue;
                }$value = (float) $raw;
                $sum += $value;
                $count++;
                if ($mapped) {
                    [$key,$factor,$offset] = $mapped;
                    $canonical = $value * $factor + $offset;
                    $values[$key][] = $canonical;
                    $needsReview = (in_array($key, ['bsw', 'water_cut', 'wlr', 'gvf']) && ($canonical < 0 || $canonical > 100)) || (in_array($key, ['oil_rate', 'gas_rate', 'water_rate', 'pressure']) && $canonical < 0) || (in_array($key, ['po', 'pw', 'pg']) && $canonical <= 0) || ($key === 'temperature' && $canonical < -459.67);
                    if ($needsReview) {
                        $flagCounts[$key] = ($flagCounts[$key] ?? 0) + 1;
                        if (count($flags) < 200) {
                            $flags[] = ['column' => $column, 'value' => $value, 'row_index' => $rowIndex, 'reason' => 'Review the recorded range or signed value; raw measurements were preserved.'];
                        }
                    }
                }
            }
            if ($count) {
                $full[$column] = $sum / $count;
            }
        }
        $avg = fn ($key) => empty($values[$key]) ? null : array_sum($values[$key]) / count($values[$key]);
        $keys = ['oil_rate', 'gas_rate', 'water_rate', 'water_cut', 'bsw', 'wlr', 'gvf', 'gor', 'po', 'pw', 'pg', 'bo', 'bw', 'bg', 'z_factor', 'rst', 'cumulative_oil_volume', 'cumulative_water_volume', 'cumulative_gas_volume'];
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $avg($key);
        }
        $oil = $out['oil_rate'];
        $gas = $out['gas_rate'];
        $water = $out['water_rate'];
        if ($out['gor'] === null && $oil !== null && $oil > 0 && $gas !== null && $gas >= 0) {
            $out['gor'] = $gas * 1000000 / $oil;
        }
        if ($out['water_cut'] === null && $out['wlr'] !== null) {
            $out['water_cut'] = $out['wlr'];
        }
        if ($out['water_cut'] === null && $oil !== null && $water !== null && $oil >= 0 && $water >= 0 && ($oil + $water) > 0) {
            $out['water_cut'] = $water / ($oil + $water) * 100;
        }
        $out['wlr'] ??= $out['water_cut'];
        foreach (['pressure', 'temperature'] as $key) {
            $out[$key] = $out['avg_'.$key] = $avg($key);
            $out['min_'.$key] = empty($values[$key]) ? null : min($values[$key]);
            $out['max_'.$key] = empty($values[$key]) ? null : max($values[$key]);
        }
        $out['safety_issues'] = ['quality_issues' => $flags];
        $out['quality_flag_counts'] = $flagCounts;
        $out['source_fields'] = ['gor' => empty($values['gor']) ? 'derived_from_standard_rates' : 'measured'];
        $out['normalization_version'] = 'explicit_log_units_v2';
        $out['units'] = ['oil_rate' => 'STB/d', 'gas_rate' => 'MMscf/d', 'water_rate' => 'STB/d', 'pressure' => 'psia', 'temperature' => '°F', 'gor' => 'scf/STB'];

        return ['metrics' => $out, 'full_average_row' => $full];
    }

    private function column(string $column): ?array
    {
        if (! preg_match('/^(.*?)\s*[\[(]([^\])]+)[\])]$/u', trim($column), $m)) {
            return null;
        }
        $name = preg_replace('/[^a-z0-9]/', '', strtolower($m[1]));
        $unit = strtolower(str_replace([' ', '³', '°'], ['', '3', ''], trim($m[2])));
        $key = match ($name) {
            'qosc','oilrate' => 'oil_rate','qgsc','gasrate' => 'gas_rate','qwsc','waterrate' => 'water_rate','pl','pressure','whfp' => 'pressure','tl','temperature','temp' => 'temperature','wc','watercut' => 'water_cut','wlr','wlrc' => 'wlr','bsw','bswsc' => 'bsw','gvf','gvflc' => 'gvf','gor','gorsc' => 'gor','polc','oildensity' => 'po','pwlc','waterdensity' => 'pw','pglc','gasdensity' => 'pg','bo' => 'bo','bw' => 'bw','bg' => 'bg','rst' => 'rst','zfactor' => 'z_factor',default => null
        };
        if (! $key) {
            return null;
        }
        if (in_array($key, ['oil_rate', 'water_rate'])) {
            $factor = match ($unit) {
                'stb/d','bbl/d','b/d' => 1,'m3/d','sm3/d' => 6.28981077,default => null
            };
        } elseif ($key === 'gas_rate') {
            $factor = match ($unit) {
                'mmscf/d' => 1,'mscf/d','mcf/d' => 0.001,'scf/d' => 0.000001,'m3/d','sm3/d' => 0.0000353146667,'km3/d','ksm3/d','10^3m3/d' => 0.0353146667,default => null
            };
        } elseif ($key === 'pressure') {
            $factor = match ($unit) {
                'psia' => 1,'bara' => 14.5037738,default => null
            };
        } elseif ($key === 'temperature') {
            return match ($unit) {
                'f','degf' => [$key, 1, 0],'c','degc' => [$key, 1.8, 32],default => null
            };
        } elseif (in_array($key, ['bo', 'bw', 'bg'])) {
            $factor = in_array($unit, ['sm3/m3', 'm3/m3']) ? 1 : null;
        } elseif ($key === 'rst') {
            $factor = $unit === 'scf/stb' ? 1 : null;
        } elseif ($key === 'z_factor') {
            $factor = in_array($unit, ['-', '1']) ? 1 : null;
        } elseif ($key === 'gor') {
            $factor = match ($unit) {
                'scf/stb' => 1,'m3/m3','sm3/sm3' => 5.61458333,default => null
            };
        } elseif (in_array($key, ['po', 'pw', 'pg'])) {
            $factor = $unit === 'kg/m3' ? 1 : null;
        } else {
            $factor = $unit === '%' ? 1 : null;
        }

        return $factor === null ? null : [$key, $factor, 0];
    }
}
