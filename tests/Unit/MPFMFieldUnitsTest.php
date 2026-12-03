<?php

namespace Tests\Unit;

use App\Models\MPFMTest;
use App\Services\MPFMTestService;
use PHPUnit\Framework\TestCase;

class MPFMFieldUnitsTest extends TestCase
{
    private function calculate(array $values): array
    {
        $test = new MPFMTest;
        $test->setRawAttributes($values);
        return (new MPFMTestService)->calculateKPIs($test);
    }

    public function test_field_rate_units_produce_scf_per_stb_and_consistent_liquid_rates(): void
    {
        $result = $this->calculate(['oil_rate'=>100,'gas_rate'=>1,'water_cut'=>20]);
        $this->assertSame(10000.0, $result['gor']);
        $this->assertSame(25.0, $result['water_rate']);
        $this->assertSame(125.0, $result['total_liquid_rate']);
        $this->assertSame('field_units_v2', $result['calculation_version']);
    }

    public function test_missing_zero_and_incompatible_conditions_are_not_fabricated(): void
    {
        $result = $this->calculate(['oil_rate'=>100,'gas_rate'=>0,'water_cut'=>0,'pressure'=>200]);
        $this->assertSame(0.0, $result['gor']);
        $this->assertSame(0.0, $result['water_rate']);
        $this->assertNull($result['gvf']);
        $this->assertNull($result['productivity_index']);
        $this->assertNull($result['total_production_rate']);
        $this->assertNull($result['bsw']);
        $unknown = $this->calculate(['qo_lc'=>100,'qg_sc'=>1]);
        $this->assertNull($unknown['gor']);
        $this->assertNull($unknown['water_rate']);
    }

    public function test_zero_oil_and_all_water_do_not_divide_by_zero(): void
    {
        $result = $this->calculate(['oil_rate'=>0,'gas_rate'=>1,'water_cut'=>100]);
        $this->assertNull($result['gor']);
        $this->assertNull($result['water_rate']);
    }
}
