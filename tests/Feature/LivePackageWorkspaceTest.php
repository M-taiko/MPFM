<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LivePackageWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function setupPackage(): array
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(8, 0));
        $department = Department::where('code', 'WELL_TESTING')->firstOrFail();
        $crew = [];
        $package = EquipmentPackage::create(['department_id' => $department->id, 'code' => 'LIVE-PKG', 'name' => 'Live package']);
        foreach (['supervisor', 'operator', 'assistant_operator', 'helper'] as $job) {
            $u = User::factory()->create();
            DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $department->id, 'job' => $job]);
            $crew[$job] = $u;
            $package->assignments()->create(['user_id' => $u->id, 'job' => $job, 'starts_at' => now()->subDay(), 'approved_by' => $u->id, 'reason' => 'Test roster', 'capabilities' => $job === 'helper' ? ['view'] : ['view', 'record', 'simulate', 'prepare_report', 'compare']]);
        }
        $field = OilField::create(['name' => 'Test field', 'code' => 'LIVE', 'status' => 'active']);
        $tower = Tower::create(['name' => 'Test site', 'code' => 'LIVE', 'oil_field_id' => $field->id, 'status' => 'active']);
        $string = OilString::create(['name' => 'Test well', 'code' => 'LIVE', 'tower_id' => $tower->id, 'status' => 'active']);
        $this->actingAs($crew['supervisor'])->post(route('well_testing.store'), ['equipment_package_id' => $package->id, 'oil_field_id' => $field->id, 'tower_id' => $tower->id, 'oil_string_id' => $string->id, 'test_date' => '2026-12-10', 'test_time' => '12:00', 'shift' => 'morning'])->assertSessionHasNoErrors();
        $request = TVTestRequest::latest('id')->first();
        $well = $request->wells->first();

        return compact('crew', 'package', 'request', 'well');
    }

    private function reading(string $time, int $step, float $oil): array
    {
        return ['batch_id' => (string) Str::uuid(), 'source' => 'manual', 'choke_step_id' => $step, 'readings' => [['recorded_at' => $time, 'oil_rate' => $oil, 'gas_rate' => 1, 'water_cut' => 10, 'pressure' => 200, 'temperature' => 100, 'gor' => null, 'notes' => null]]];
    }

    public function test_every_current_crew_member_gets_a_direct_link_and_permissions_are_enforced(): void
    {
        $f = $this->setupPackage();
        $url = route('tv_test_requests.live', ['tvTestRequest' => $f['request']->id, 'well' => $f['well']->id]);
        $this->assertDatabaseCount('notifications', 4);
        foreach ($f['crew'] as $job => $user) {
            $notification = $user->notifications()->first();
            $this->assertSame($url, $notification->data['url']);
            $this->actingAs($user)->get($url)->assertOk()->assertSee('Three-phase separator');
            $this->get(route('my_work.index'))->assertOk()->assertSee('Well test #'.$f['well']->id);
            if ($job === 'helper') {
                $this->get($url)->assertDontSee('id="save-readings"', false);
                $this->postJson(route('well_testing.begin', $f['well']))->assertForbidden();
            } else {
                $this->get($url)->assertSee('id="save-readings"', false);
                $this->postJson(route('well_testing.begin', $f['well']))->assertOk();
            }
        }
        $this->assertDatabaseCount('package_deployments', 0);
        $this->assertSame(1, DB::table('operation_audits')->where('event', 'test.started')->count());
        $this->actingAs($f['crew']['operator'])->get(route('well_testing.show', $f['well']))->assertRedirect($url);
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $f['package']->assignments()->where('user_id', $f['crew']['operator']->id)->update(['ends_at' => now()]);
        $this->actingAs($f['crew']['operator'])->get($url)->assertForbidden();
        $this->postJson(route('well_testing.begin', $f['well']))->assertForbidden();
    }

    public function test_operator_can_complete_choke_and_simulation_workflow_without_individual_assignment(): void
    {
        $f = $this->setupPackage();
        $well = $f['well'];
        $this->assertNull($well->operator_id);
        $this->actingAs($f['crew']['operator']);
        $this->postJson(route('well_testing.begin', $well))->assertOk();
        foreach ([[16, '10:00', '10:30', 100], [32, '11:00', '11:30', 200]] as [$choke,$start,$reading,$oil]) {
            $this->postJson(route('well_testing.steps.store', $well), ['label' => 'Measured '.$choke, 'choke_64ths' => $choke, 'started_at' => '2026-12-10T'.$start])->assertOk();
            $step = $well->chokeSteps()->latest('id')->first();
            $this->postJson(route('tv_test_requests.readings.store', [$f['request'], $well]), $this->reading('2026-12-10 '.$reading.':00', $step->id, $oil))->assertCreated();
            $this->postJson(route('well_testing.steps.finish', [$well, $step]), ['ended_at' => '2026-12-10T'.$reading])->assertOk();
        }
        $this->postJson(route('well_testing.simulate', $well), ['target' => 24])->assertOk();
        $this->assertEquals(150, $well->simulations()->first()->results['estimates']['oil_rate']);
        $feed = $this->getJson(route('tv_test_requests.readings', [$f['request'], 'well' => $well->id]));
        $feed->assertOk()->assertJsonCount(2, 'workspace.steps')->assertJsonCount(1, 'workspace.simulations')->assertJsonPath('workspace.can_record', true);
        $this->postJson(route('well_testing.report', $well), ['reading_ids' => $well->readings()->pluck('id')->all()])->assertOk();
        $this->assertSame('submitted', $well->fresh()->status);
        $this->getJson(route('tv_test_requests.readings', [$f['request'], 'well' => $well->id]))->assertJsonPath('workspace.can_record', false)->assertJsonPath('workspace.can_report', false);
        $this->postJson(route('well_testing.simulate', $well), ['target' => 24])->assertUnprocessable();
    }

    public function test_view_only_permissions_and_missing_measurements_are_respected(): void
    {
        $f = $this->setupPackage();
        $well = $f['well'];
        $operator = $f['crew']['operator'];
        $this->actingAs($operator)->postJson(route('well_testing.simulate', $well), ['target' => 24])->assertUnprocessable();
        $f['package']->assignments()->where('user_id', $operator->id)->update(['capabilities' => json_encode(['view'])]);
        $this->get(route('tv_test_requests.live', [$f['request'], 'well' => $well->id]))->assertOk()->assertDontSee('id="save-readings"', false);
        $this->postJson(route('well_testing.begin', $well))->assertForbidden();
        $this->postJson(route('well_testing.steps.store',$well),[])->assertForbidden();
        $this->getJson(route('tv_test_requests.readings',[$f['request'], 'well' => 999999]))->assertNotFound();
    }
}
