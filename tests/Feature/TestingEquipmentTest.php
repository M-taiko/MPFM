<?php

namespace Tests\Feature;

use App\Models\OilField;
use App\Models\OilString;
use App\Models\TestVessel;
use App\Models\TestVesselTest;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TestingEquipmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($user);
    }

    private function history(): array
    {
        $tag = 'EQUIP-'.Str::uuid();
        $field = OilField::create(['name' => 'Equipment field', 'code' => $tag, 'status' => 'active']);
        $tower = Tower::create(['name' => 'Equipment site', 'code' => $tag, 'oil_field_id' => $field->id, 'status' => 'active']);
        $well = OilString::create(['name' => 'Equipment well', 'code' => $tag, 'tower_id' => $tower->id, 'status' => 'active']);
        $unit = TestVessel::create(['name' => 'Portable package', 'code' => $tag, 'equipment_type' => 'portable_package', 'serial_number' => 'QA-SERIAL', 'status' => 'active', 'oil_field_id' => $field->id]);
        $test = TestVesselTest::create(['test_vessel_id' => $unit->id, 'user_id' => auth()->id(), 'oil_field_id' => $field->id, 'tower_id' => $tower->id, 'oil_string_id' => $well->id, 'test_date' => '2026-12-01', 'shift' => 'morning', 'status' => 'approved', 'oil_rate' => 100, 'gas_rate' => 1, 'water_cut' => 10, 'pressure' => 200, 'temperature' => 110]);

        return compact('unit', 'well', 'test');
    }

    public function test_historical_and_general_equipment_relationships_eager_load()
    {
        $f = $this->history();
        $test = TestVesselTest::with(['testVessel', 'testingUnit'])->findOrFail($f['test']->id);
        $this->assertTrue($test->testVessel->is($f['unit']));
        $this->assertTrue($test->testingUnit->is($f['unit']));
        $this->get('/mpfm-tests/string-analysis/'.$f['well']->id.'?filter=alerts')->assertOk();
    }

    public function test_directory_forms_and_details_are_generic_and_type_filterable()
    {
        $f = $this->history();
        foreach (['/test-vessels', '/test-vessels/create', '/test-vessels/'.$f['unit']->id, '/test-vessels/'.$f['unit']->id.'/edit'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/test-vessels?equipment_type=portable_package&q=QA-SERIAL')->assertOk()->assertSee('Portable package')->assertSee('Portable test package');
        $this->get('/test-vessels?equipment_type=flow_meter&q=QA-SERIAL')->assertOk()->assertSee('No equipment matches');
    }

    public function test_equipment_types_and_optional_identity_can_be_created_and_updated()
    {
        $code = 'QA-'.Str::uuid();
        $data = ['name' => 'General flow meter', 'code' => $code, 'equipment_type' => 'flow_meter', 'manufacturer' => 'QA Maker', 'equipment_model' => 'QA Model', 'serial_number' => 'QA-01', 'status' => 'active'];
        $this->post('/test-vessels', $data)->assertSessionHasNoErrors()->assertRedirect();
        $unit = TestVessel::where('code', $code)->firstOrFail();
        $this->assertSame('flow_meter', $unit->equipment_type);
        $data['name'] = 'Updated flow meter';
        $data['status'] = 'maintenance';
        $this->put('/test-vessels/'.$unit->id, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('maintenance', $unit->fresh()->status);
        $data['equipment_type'] = 'invalid';
        $this->put('/test-vessels/'.$unit->id, $data)->assertSessionHasErrors('equipment_type');
    }

    public function test_equipment_with_history_cannot_be_deleted_and_unused_units_can()
    {
        $f = $this->history();
        $this->delete('/test-vessels/'.$f['unit']->id)->assertSessionHasErrors('delete');
        $this->assertNotSoftDeleted($f['unit']);
        $empty = TestVessel::create(['name' => 'Empty unit', 'code' => 'QA-'.Str::uuid(), 'status' => 'inactive']);
        $this->delete('/test-vessels/'.$empty->id)->assertRedirect();
        $this->assertSoftDeleted($empty);
    }

    public function test_formatting_configuration_protects_relationship_method_names()
    {
        $config = json_decode(file_get_contents(base_path('pint.json')), true);
        $this->assertFalse($config['rules']['php_unit_method_casing']);
        $this->assertTrue(method_exists(TestVesselTest::class, 'testVessel'));
    }
}
