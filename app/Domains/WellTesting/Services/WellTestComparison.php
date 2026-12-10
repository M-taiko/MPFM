<?php

namespace App\Domains\WellTesting\Services;

class WellTestComparison
{
    public function normalize(array $values, string $profile): array
    {
        // Explicit source-unit profiles avoid guessing units in historic MPFM imports.
        if (in_array($profile, ['metric', 'metric_k'], true)) {
            if (isset($values['oil_rate'])) {
                $values['oil_rate'] *= 6.28981077;
            }
            if (isset($values['gas_rate'])) {
                $values['gas_rate'] *= ($profile === 'metric_k' ? 1000 : 1) * 35.3146667 / 1000000;
            }
            if (isset($values['pressure'])) {
                $values['pressure'] *= 14.5037738;
            }
            if (isset($values['temperature'])) {
                $values['temperature'] = $values['temperature'] * 9 / 5 + 32;
            }
            if (isset($values['gor'])) {
                $values['gor'] *= 5.61458333;
            }
        }

        return $values;
    }

    public function compare(array $measured, array $mpfm): array
    {
        $rows = [];
        foreach (['oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor', 'api_gravity', 'bsw', 'gas_sg', 'water_sg'] as $key) {
            $a = $measured[$key] ?? null;
            $b = $mpfm[$key] ?? null;
            $rows[$key] = ['well_test' => $a, 'mpfm' => $b, 'difference' => $a !== null && $b !== null ? (float) $a - (float) $b : null, 'percent' => $a !== null && $b !== null && (float) $b != 0 ? 100 * ((float) $a - (float) $b) / abs((float) $b) : null];
        }

        return $rows;
    }
}
