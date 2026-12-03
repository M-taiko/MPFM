<?php

namespace App\Services;

use App\Models\MPFMOperationalPlan;
use App\Models\MPFMTest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MPFMTestService
{
    /**
     * Calculate KPIs for an MPFM test
     */
    public function calculateKPIs(MPFMTest $test): array
    {
        // Canonical manual-test contract: oil STB/day, gas MMscf/day, water cut percent.
        // Historical LC/SC columns can carry different units: never silently mix them.
        $number = fn ($key) => is_numeric($test->$key) ? (float) $test->$key : null;
        $oil = $number('oil_rate');
        $gas = $number('gas_rate');
        $cut = $number('water_cut');
        $water = $oil !== null && $cut !== null && $cut >= 0 && $cut < 100
            ? $oil * $cut / (100 - $cut) : null;
        $liquid = $oil !== null && $water !== null ? $oil + $water : null;
        $kpis = [
            'calculation_version' => 'field_units_v2',
            'units' => ['oil_rate' => 'STB/day', 'gas_rate' => 'MMscf/day', 'water_rate' => 'STB/day', 'gor' => 'scf/STB', 'total_liquid_rate' => 'STB/day'],
            'gor' => $oil !== null && $oil > 0 && $gas !== null ? round($gas * 1000000 / $oil, 4) : null,
            'wlr' => $cut,
            'bsw' => $number('bsw'),
            'water_rate' => $water !== null ? round($water, 2) : null,
            'total_liquid_rate' => $liquid !== null ? round($liquid, 2) : null,
            // Gas and liquid rates cannot be added without a common volumetric basis.
            'total_production_rate' => null,
            'gvf' => $number('gvf'),
            // A measured pressure alone does not provide reservoir-to-bottomhole drawdown.
            'productivity_index' => null,
            'unavailable_reasons' => [
                'total_production_rate' => 'Gas and liquid have different rate units.',
                'productivity_index' => 'Reservoir pressure and flowing bottomhole pressure are required.',
                'gvf' => 'Use measured GVF or validated volumes at matching conditions.',
            ],
            'source_fields' => ['oil_rate_source' => $oil !== null ? 'oil_rate' : 'missing', 'gas_rate_source' => $gas !== null ? 'gas_rate' : 'missing', 'water_rate_source' => $water !== null ? 'derived_from_oil_rate_and_water_cut' : 'missing'],
        ];
        foreach (['po' => 'po_lc', 'pw' => 'pw_lc', 'pg' => 'pg_lc', 'mo' => 'mo_lc', 'mw' => 'mw_lc', 'mg' => 'mg_lc', 'bo' => 'bo', 'bw' => 'bw', 'bg' => 'bg', 'z_factor' => 'z_factor', 'rst' => 'rst'] as $key => $source) {
            $kpis[$key] = $number($source);
        }

        return $kpis;
    }

    /**
     * Create or update MPFM test with calculated KPIs
     */
    public function createOrUpdate(array $data, ?MPFMTest $test = null): MPFMTest
    {
        if (array_key_exists('status', $data) && $data['status'] === null) {
            unset($data['status']);
        }
        if (isset($data['status']) && ! in_array($data['status'], ['draft', 'submitted'], true)) {
            throw ValidationException::withMessages(['status' => 'Use the dedicated review action to approve or reject a test.']);
        }

        return DB::transaction(function () use ($data, $test) {
            if ($test) {
                $test = MPFMTest::whereKey($test->id)->lockForUpdate()->firstOrFail();
                if (! in_array($test->status, ['draft', 'rejected'], true)) {
                    throw ValidationException::withMessages(['status' => 'Submitted and approved tests cannot be edited through the measurement form.']);
                }
                $test->update($data);
            } else {
                $test = MPFMTest::create(array_merge(['status' => 'draft'], $data));
            }
            $test->refresh();
            $test->update(['calculated_kpis' => $this->calculateKPIs($test)]);
            if (auth()->user()) {
                app(ReportHistory::class)->capture($test, auth()->user(), 'measurements.saved');
            }

            return $test->fresh();
        }, 3);
    }

    /**
     * Validate operator access to create test for given assets
     */
    public function validateOperatorAccess($user, $oilFieldId, $towerId, $oilStringId): bool
    {
        // Admins and supervisors have full access
        if ($user->hasAnyRole(['admin', 'mpfm_supervisor'])) {
            return true;
        }

        // Operators can only create tests for assets assigned to them
        if ($user->hasRole('mpfm_operator')) {
            $hasAccess = MPFMOperationalPlan::where('assigned_user_id', $user->id)
                ->where('oil_field_id', $oilFieldId)
                ->where('tower_id', $towerId)
                ->where(function ($query) use ($oilStringId) {
                    $query->whereJsonContains('assigned_oil_string_ids', $oilStringId);
                })
                ->where('status', 'active')
                ->exists();

            return $hasAccess;
        }

        return false;
    }
}
