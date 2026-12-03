<?php

namespace Tests\Unit;

use App\Services\LogMeasurementSummary;
use PHPUnit\Framework\TestCase;

class LogMeasurementSummaryTest extends TestCase
{
    public function test_explicit_field_headers_keep_missing_properties_unknown(): void
    {
        $data = ['Date & Time' => '2026-12-03 15:00:00', 'qo_sc[STB/d]' => 100, 'qg_sc[MMScf/d]' => 1, 'qw_sc[STB/d]' => 25, 'pl[psia]' => 200, 'tl[F]' => 90];
        $result = (new LogMeasurementSummary)->fromRows([$data], array_keys($data));
        $m = $result['metrics'];
        $this->assertEquals(100, $m['oil_rate']);
        $this->assertEquals(10000, $m['gor']);
        $this->assertEquals(20, $m['water_cut']);
        $this->assertEquals(200, $m['avg_pressure']);
        $this->assertEquals(90, $m['avg_temperature']);
        foreach (['gvf', 'bsw', 'po', 'pw', 'pg', 'cumulative_oil_volume'] as $key) {
            $this->assertNull($m[$key]);
        }$this->assertArrayNotHasKey('Date & Time', $result['full_average_row']);
    }

    public function test_metric_standard_rates_convert_and_zero_is_preserved(): void
    {
        $row = ['qo_sc[m3/d]' => 1, 'qg_sc[m3/d]' => 1000, 'qw_sc[m3/d]' => 0, 'pl[bara]' => 1, 'tl[DegC]' => 0, 'BSW[%]' => 5];
        $m = (new LogMeasurementSummary)->fromRows([$row], array_keys($row))['metrics'];
        $this->assertEqualsWithDelta(6.28981077, $m['oil_rate'], 0.000001);
        $this->assertEqualsWithDelta(0.0353146667, $m['gas_rate'], 0.000001);
        $this->assertEquals(32, $m['avg_temperature']);
        $this->assertEquals(0, $m['water_cut']);
        $this->assertEquals(5, $m['bsw']);
    }

    public function test_unknown_or_gauge_pressure_units_do_not_get_guessed(): void
    {
        $row = ['Oil Rate' => 20, 'pl[psig]' => 100, 'tl[unknown]' => 80, 'qo_lc[m3/d]' => 1];
        $m = (new LogMeasurementSummary)->fromRows([$row], array_keys($row))['metrics'];
        foreach (['oil_rate', 'gor', 'avg_pressure', 'avg_temperature'] as $key) {
            $this->assertNull($m[$key]);
        }
    }

    public function test_percent_gvf_is_not_treated_as_a_fraction_and_negative_source_is_preserved(): void
    {
        $row = ['GVF[%]' => 89.5, 'BSW[%]' => -3, 'qw_sc[STB/d]' => -5];
        $m = (new LogMeasurementSummary)->fromRows([$row], array_keys($row))['metrics'];
        $this->assertEquals(89.5, $m['gvf']);
        $this->assertEquals(-3, $m['bsw']);
        $this->assertEquals(-5, $m['water_rate']);
        $this->assertArrayNotHasKey('gvf', $m['quality_flag_counts']);
        $this->assertCount(2, $m['safety_issues']['quality_issues']);
    }
}
