<?php

namespace Tests\Feature;

use App\Models\OilField;
use App\Models\OilString;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\User;
use App\Services\AssetOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnifiedAssetDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
    }

    private function manager(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        return $user;
    }

    private function field(array $attributes = []): OilField
    {
        return OilField::create($attributes + ['name' => 'Directory test field', 'code' => 'QA-'.Str::uuid(), 'status' => 'active', 'environment' => 'onshore']);
    }

    public function test_directory_details_forms_and_dashboard_render(): void
    {
        $this->actingAs($this->manager());
        $field = $this->field();
        $tower = Tower::create(['oil_field_id' => $field->id, 'name' => 'Desert site', 'code' => 'QA-'.Str::uuid(), 'tower_type' => 'desert_wellsite', 'status' => 'maintenance']);
        $well = OilString::create(['tower_id' => $tower->id, 'name' => 'Test well', 'code' => 'QA-'.Str::uuid(), 'status' => 'active', 'string_number' => 2]);
        foreach (['/oil-fields', '/towers', '/oil-strings', '/oil-fields/create', "/oil-fields/{$field->id}", "/oil-fields/{$field->id}/edit", "/towers/{$tower->id}", "/towers/{$tower->id}/edit", "/towers/create?oil_field_id={$field->id}", "/oil-strings/{$well->id}", "/oil-strings/{$well->id}/edit", "/oil-strings/create?tower_id={$tower->id}", '/dashboard'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/oil-fields/{$field->id}")->assertSee('Add tower / site')->assertSee('Desert wellsite');
        $this->get("/towers/{$tower->id}")->assertSee('Add well')->assertSee('String 2');
        $this->get('/oil-fields?environment=offshore&q=Directory+test+field')->assertDontSee('Explore field');
    }

    public function test_create_update_and_delete_follow_the_parent_hierarchy(): void
    {
        $this->actingAs($this->manager());
        $code = 'QA-'.Str::uuid();
        $this->post('/oil-fields', ['name' => 'New field', 'code' => $code, 'environment' => 'onshore', 'water_depth_m' => 20, 'status' => 'maintenance'])->assertSessionHasNoErrors()->assertRedirect();
        $field = OilField::where('code', $code)->firstOrFail();
        $this->assertNull($field->water_depth_m);
        $this->post('/towers', ['oil_field_id' => $field->id, 'name' => 'Site', 'code' => $code.'-T', 'tower_type' => 'desert_wellsite', 'status' => 'active'])->assertSessionHasNoErrors();
        $tower = $field->towers()->firstOrFail();
        $this->post('/oil-strings', ['tower_id' => $tower->id, 'name' => 'Well', 'code' => $code.'-W', 'string_number' => 3, 'status' => 'active'])->assertRedirect(route('towers.show', $tower));
        $well = $tower->oilStrings()->firstOrFail();
        $this->put('/oil-strings/'.$well->id, ['tower_id' => $tower->id, 'name' => 'Updated well', 'code' => $well->code, 'string_number' => 4, 'status' => 'maintenance'])->assertSessionHasNoErrors()->assertRedirect(route('oil_strings.show', $well));
        $this->assertSame(4, (int) $well->fresh()->string_number);
        $this->delete('/oil-fields/'.$field->id)->assertSessionHasErrors('delete');
        $this->delete('/towers/'.$tower->id)->assertSessionHasErrors('delete');
        $this->delete('/oil-strings/'.$well->id)->assertRedirect(route('towers.show', $tower));
        $this->assertSoftDeleted($well);
        $this->delete('/towers/'.$tower->id)->assertRedirect(route('oil_fields.show', $field));
        $this->assertSoftDeleted($tower);
        $this->delete('/oil-fields/'.$field->id)->assertRedirect(route('oil_fields.index'));
        $this->assertSoftDeleted($field);
    }

    public function test_validation_and_read_only_permissions_are_enforced(): void
    {
        $field = $this->field();
        $user = User::factory()->create();
        $this->actingAs($user)->get('/oil-fields')->assertOk();
        $this->post('/oil-fields', [])->assertForbidden();
        $this->delete('/oil-fields/'.$field->id)->assertForbidden();
        $this->actingAs($this->manager());
        $this->post('/oil-fields', ['name' => 'Bad field', 'code' => 'BAD-'.Str::uuid(), 'status' => 'active', 'environment' => 'invalid', 'latitude' => 91])->assertSessionHasErrors(['environment', 'latitude']);
        $field->delete();
        $this->post('/towers', ['oil_field_id' => $field->id, 'name' => 'Invalid parent', 'code' => 'BAD-'.Str::uuid(), 'tower_type' => 'desert_wellsite', 'status' => 'active'])->assertSessionHasErrors('oil_field_id');
    }

    public function test_legacy_locations_redirect_and_cannot_be_modified(): void
    {
        $this->actingAs($this->manager());
        $this->get('/locations')->assertRedirect(route('oil_fields.index'));
        $this->get('/locations/create')->assertRedirect(route('oil_fields.create'));
        $this->post('/locations', [])->assertStatus(405);
    }

    public function test_statistics_include_unassigned_fields_and_exclude_deleted_ancestors(): void
    {
        $before = app(AssetOverview::class)->build();
        $field = $this->field(['environment' => null]);
        $tower = Tower::create(['oil_field_id' => $field->id, 'name' => 'Site', 'code' => 'QA-'.Str::uuid(), 'tower_type' => 'desert_wellsite', 'status' => 'active']);
        OilString::create(['tower_id' => $tower->id, 'name' => 'Well', 'code' => 'QA-'.Str::uuid(), 'status' => 'active']);
        $after = app(AssetOverview::class)->build();
        $this->assertSame($before['fields'] + 1, $after['fields']);
        $this->assertSame($before['wells'] + 1, $after['wells']);
        $this->assertSame((int) ($before['types']['unclassified'] ?? 0) + 1, (int) $after['types']['unclassified']);
        $field->delete();
        $this->assertSame($before['wells'], app(AssetOverview::class)->build()['wells']);
    }

    public function test_wells_with_integrity_history_cannot_be_deleted(): void
    {
        $this->actingAs($this->manager());
        $field = $this->field();
        $tower = Tower::create(['oil_field_id' => $field->id, 'name' => 'Site', 'code' => 'QA-'.Str::uuid(), 'tower_type' => 'platform', 'status' => 'active']);
        $well = OilString::create(['tower_id' => $tower->id, 'name' => 'Well', 'code' => 'QA-'.Str::uuid(), 'status' => 'active']);
        $well->integrityProfile()->create([]);
        $this->delete('/oil-strings/'.$well->id)->assertSessionHasErrors('delete');
        $this->assertNotSoftDeleted($well);
    }

    public function test_testing_unit_assignment_checks_field_ownership(): void
    {
        $this->actingAs($this->manager());
        $field = $this->field();
        $other = $this->field();
        $vessel = TestVessel::create(['name' => 'Available unit', 'code' => 'QA-'.Str::uuid(), 'status' => 'active']);
        $this->post(route('oil_fields.vessels.assign', $field), ['test_vessel_id' => $vessel->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals($field->id, $vessel->fresh()->oil_field_id);
        $this->delete(route('oil_fields.vessels.release', [$other, $vessel]))->assertNotFound();
        $this->post(route('oil_fields.vessels.assign', $other), ['test_vessel_id' => $vessel->id])->assertNotFound();
        $this->delete(route('oil_fields.vessels.release', [$field, $vessel]))->assertRedirect();
        $this->assertNull($vessel->fresh()->oil_field_id);
    }

    public function test_all_dashboard_personas_render(): void
    {
        $this->actingAs($this->manager());
        foreach (['admin', 'manager', 'supervisor', 'production', 'reservoir', 'operator'] as $persona) {
            $this->get('/dashboard?view='.$persona)->assertOk();
        }
    }
}
