<?php

namespace App\Domains\WellTesting\Services;

use Illuminate\Validation\ValidationException;

class ChokeSimulation
{
    public function calculate(array $points, float $target): array
    {
        usort($points, fn ($a, $b) => $a['choke_64ths'] <=> $b['choke_64ths']);
        $unique = array_unique(array_column($points, 'choke_64ths'));
        if (count($unique) < 2) {
            throw ValidationException::withMessages(['target' => 'At least two distinct measured choke openings with readings are required.']);
        }
        if ($target < $points[0]['choke_64ths'] || $target > $points[count($points) - 1]['choke_64ths']) {
            throw ValidationException::withMessages(['target' => 'Target must be inside the measured choke range. Extrapolation is not supported.']);
        }
        $lo = $points[0];
        $hi = end($points);
        foreach ($points as $p) {
            if ($p['choke_64ths'] <= $target) {
                $lo = $p;
            }if ($p['choke_64ths'] >= $target) {
                $hi = $p;
                break;
            }
        }
        $ratio = $hi['choke_64ths'] == $lo['choke_64ths'] ? 0 : ($target - $lo['choke_64ths']) / ($hi['choke_64ths'] - $lo['choke_64ths']);
        $result = [];
        foreach (['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature'] as $key) {
            $result[$key] = round($lo[$key] + ($hi[$key] - $lo[$key]) * $ratio, 4);
        }

        return ['target_64ths' => $target, 'lower' => $lo, 'upper' => $hi, 'estimates' => $result, 'basis' => 'Piecewise linear interpolation of measured step averages. No extrapolation. Conditions must be comparable; not a physics-based multiphase forecast.'];
    }
}
