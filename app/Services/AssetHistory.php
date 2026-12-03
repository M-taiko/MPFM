<?php

namespace App\Services;

use App\Models\OilString;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AssetHistory
{
    public function wellHasHistory(OilString $well): bool
    {
        return $this->hasHistory('oil_string_id', $well->id);
    }

    public function hasHistory(string $column, int $id): bool
    {
        // Include archived history: deleting an asset must never hide recorded work.
        foreach (['mpfm_tests', 'test_vessel_tests', 'wireline_operations', 'plan_tasks', 'tasks',
            'mpfm_operational_plans', 'tv_test_requests',
            'tv_test_request_wells', 'well_integrity_profiles', 'well_integrity_annuli',
            'well_integrity_annulus_readings', 'well_barrier_elements', 'well_integrity_tests', 'well_integrity_inspections',
            'well_integrity_anomalies', 'wellhead_checks'] as $table) {
            if (Schema::hasColumn($table, $column) && DB::table($table)->where($column, $id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
