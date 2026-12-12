<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Stimulation\Models\PackageStimulationEquipment;
use App\Domains\Stimulation\Models\StimulationEquipment;
use App\Domains\Stimulation\Services\PackageReadiness;
use App\Domains\Stimulation\Services\StimulationAccess;
use App\Domains\Stimulation\Services\StimulationEquipmentService;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\User;
use Database\Seeders\StimulationDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StimulationFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = Department::where('code', 'STIMULATION')->firstOrFail();
    }

    private function person(?string $job): User
    {
        $u = User::factory()->create(['department_id' => $this->dept->id]);
        if ($job) {
            DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $this->dept->id, 'job' => $job]);
        }

        return $u;
    }

    private function package(string $code = 'P1'): EquipmentPackage
    {
        return EquipmentPackage::create(['department_id' => $this->dept->id, 'code' => $code, 'name' => 'Spread '.$code])->fresh();
    }

    private function equipment(array $over = []): StimulationEquipment
    {
        static $n = 0;
        $n++;

        return StimulationEquipment::create($over + ['code' => "EQ-$n", 'name' => "Unit $n", 'equipment_type' => 'pump_unit', 'status' => 'active']);
    }

    public function test_department_exists_and_roles_map_to_abilities(): void
    {
        $matrix = [
            'department_admin' => ['view' => true, 'record' => true, 'operate' => true, 'manage_equipment' => true, 'administer' => true],
            'supervisor' => ['view' => true, 'record' => true, 'operate' => true, 'manage_equipment' => true, 'administer' => false],
            'operator' => ['view' => true, 'record' => true, 'operate' => true, 'manage_equipment' => false, 'administer' => false],
            'assistant_operator' => ['view' => true, 'record' => true, 'operate' => false, 'manage_equipment' => false, 'administer' => false],
            'helper' => ['view' => true, 'record' => false, 'operate' => false, 'manage_equipment' => false, 'administer' => false],
        ];
        $access = app(StimulationAccess::class);
        foreach ($matrix as $job => $abilities) {
            $u = $this->person($job);
            foreach ($abilities as $ability => $expected) {
                $this->assertSame($expected, $access->can($u, $ability), "$job / $ability");
            }
        }
        $stranger = $this->person(null);
        $this->assertNull($access->level($stranger));
        $this->assertFalse($access->can($stranger, 'view'));
    }

    public function test_package_crew_assignment_grants_view_but_package_scope_limits_management(): void
    {
        $a = $this->package('A');
        $b = $this->package('B');
        $sup = $this->person('supervisor');
        $crewOnly = $this->person(null);
        PackageAssignment::create(['equipment_package_id' => $a->id, 'user_id' => $crewOnly->id, 'job' => 'operator', 'starts_at' => now()->subDay(), 'reason' => 'x', 'approved_by' => $sup->id]);
        $access = app(StimulationAccess::class);
        $this->assertTrue($access->can($crewOnly, 'view'));
        $this->assertTrue($access->can($crewOnly, 'operate', $a));
        $this->assertFalse($access->can($crewOnly, 'operate', $b), 'crew duty on package A must not leak to package B');
        $this->assertFalse($access->can($crewOnly, 'manage_equipment', $a));
    }

    public function test_super_admin_and_office_roles(): void
    {
        $access = app(StimulationAccess::class);
        \Spatie\Permission\Models\Role::findOrCreate('super_admin', 'web');
        \Spatie\Permission\Models\Role::findOrCreate('job_officer', 'web');
        $admin = User::factory()->create()->assignRole('super_admin');
        $officer = User::factory()->create()->assignRole('job_officer');
        $this->assertTrue($access->can($admin, 'administer'));
        $this->assertTrue($access->can($officer, 'view'));
        $this->assertFalse($access->can($officer, 'manage_equipment'), 'office roles look, they do not touch');
    }

    public function test_full_access_accounts_get_every_button(): void
    {
        \Spatie\Permission\Models\Role::findOrCreate('full_access', 'web');
        $u = User::factory()->create()->assignRole('full_access');
        $access = app(StimulationAccess::class);
        $this->assertSame('admin', $access->level($u));
        foreach (['view', 'record', 'operate', 'approve', 'manage_equipment', 'manage_stock', 'administer'] as $ability) {
            $this->assertTrue($access->can($u, $ability), $ability);
        }
        $this->actingAs($u)->get('/stimulation/operations')->assertOk()->assertSee(route('stimulation.operations.create'), false);
        $this->actingAs($u)->get('/stimulation/operations/create')->assertOk();
    }

    public function test_pages_are_gated_by_job(): void
    {
        $this->actingAs($this->person(null))->get('/stimulation')->assertForbidden();
        $this->actingAs($this->person('helper'))->get('/stimulation')->assertOk()->assertSee('Stimulation');
        $this->actingAs($this->person('helper'))->get('/stimulation/equipment')->assertOk();
        $this->actingAs($this->person('helper'))->get('/stimulation/equipment/create')->assertForbidden();
        $this->actingAs($this->person('operator'))->get('/stimulation/equipment/create')->assertForbidden();
        $this->actingAs($this->person('supervisor'))->get('/stimulation/equipment/create')->assertOk();
    }

    public function test_equipment_crud_rules(): void
    {
        $sup = $this->person('supervisor');
        $payload = ['code' => 'STM-X1', 'name' => 'Pump X', 'equipment_type' => 'pump_unit', 'status' => 'active', 'serial_number' => 'SN-1', 'capacity' => 120.5, 'capacity_unit' => 'bbl', 'max_pressure_psi' => 15000,
            'spec_keys' => ['Plunger', ''], 'spec_values' => ['3.5 in', 'ignored']];
        $this->actingAs($sup)->post('/stimulation/equipment', $payload)->assertRedirect();
        $e = StimulationEquipment::where('code', 'STM-X1')->firstOrFail();
        $this->assertSame('SN-1', $e->serial_number);
        $this->assertSame(['Plunger' => '3.5 in'], $e->specs, 'blank spec rows are dropped');
        $this->actingAs($sup)->post('/stimulation/equipment', $payload)->assertSessionHasErrors('code');
        $this->actingAs($sup)->post('/stimulation/equipment', ['equipment_type' => 'bogus'] + $payload + ['code' => 'Z'])->assertSessionHasErrors('equipment_type');
        $this->actingAs($this->person('operator'))->post('/stimulation/equipment', ['code' => 'STM-X2'] + $payload)->assertForbidden();
        $this->actingAs($sup)->put("/stimulation/equipment/{$e->id}", ['name' => 'Pump X2'] + $payload)->assertRedirect();
        $this->assertSame('Pump X2', $e->fresh()->name);
        $this->actingAs($sup)->delete("/stimulation/equipment/{$e->id}")->assertForbidden();
        $this->actingAs($this->person('department_admin'))->delete("/stimulation/equipment/{$e->id}")->assertRedirect();
        $this->assertSoftDeleted($e);
    }

    public function test_equipment_cannot_be_deleted_while_allocated(): void
    {
        $admin = $this->person('department_admin');
        $p = $this->package();
        $e = $this->equipment();
        app(StimulationEquipmentService::class)->attach($admin, $p, $e, now()->subDay(), null);
        $this->actingAs($admin)->delete("/stimulation/equipment/{$e->id}")->assertSessionHasErrors('equipment');
        $this->assertNotSoftDeleted($e);
    }

    public function test_only_department_admin_creates_packages(): void
    {
        $this->actingAs($this->person('supervisor'))->post('/stimulation/packages', ['name' => 'N', 'code' => 'N1'])->assertForbidden();
        $this->actingAs($this->person('department_admin'))->post('/stimulation/packages', ['name' => 'N', 'code' => 'N1'])->assertRedirect();
        $this->assertSame($this->dept->id, EquipmentPackage::where('code', 'N1')->firstOrFail()->department_id);
    }

    public function test_equipment_belongs_to_one_package_at_a_time(): void
    {
        $sup = $this->person('supervisor');
        $a = $this->package('A');
        $b = $this->package('B');
        $e = $this->equipment();
        $svc = app(StimulationEquipmentService::class);
        $svc->attach($sup, $a, $e, now()->subDay(), null);
        try {
            $svc->attach($sup, $b, $e, now(), null);
            $this->fail('second package must be refused');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('equipment', $ex->errors());
        }
        $period = PackageStimulationEquipment::where('equipment_package_id', $a->id)->firstOrFail();
        $svc->release($sup, $a, $period, now()->addMinute());
        $svc->attach($sup, $b, $e, now()->addHour(), null);
        $this->assertSame(2, PackageStimulationEquipment::where('stimulation_equipment_id', $e->id)->count(), 'history is kept');
    }

    public function test_attach_rules_for_status_role_and_department(): void
    {
        $sup = $this->person('supervisor');
        $p = $this->package();
        $svc = app(StimulationEquipmentService::class);
        $this->expectException(ValidationException::class);
        try {
            $svc->attach($sup, $p, $this->equipment(['status' => 'maintenance']), now(), null);
        } finally {
            $this->assertSame(0, PackageStimulationEquipment::count());
        }
    }

    public function test_operator_cannot_attach_and_other_department_package_is_not_found(): void
    {
        $p = $this->package();
        $e = $this->equipment();
        $this->actingAs($this->person('operator'))->post("/stimulation/packages/{$p->id}/equipment", ['stimulation_equipment_id' => $e->id])->assertForbidden();
        $this->actingAs($this->person('supervisor'))->post("/stimulation/packages/{$p->id}/equipment", ['stimulation_equipment_id' => $e->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, PackageStimulationEquipment::count());
        $other = EquipmentPackage::create(['department_id' => Department::where('code', 'MPFM')->value('id') ?? Department::where('code', '!=', 'STIMULATION')->value('id'), 'code' => 'OTHER', 'name' => 'Other dept']);
        $this->actingAs($this->person('supervisor'))->get("/stimulation/packages/{$other->id}")->assertNotFound();
    }

    public function test_certificate_state(): void
    {
        $today = now()->startOfDay();
        $this->assertSame('none', $this->equipment()->certState());
        $this->assertSame('expired', $this->equipment(['certificate_expires_on' => $today->copy()->subDay()])->certState());
        $this->assertSame('expiring', $this->equipment(['certificate_expires_on' => $today->copy()->addDays(10)])->certState());
        $this->assertSame('valid', $this->equipment(['certificate_expires_on' => $today->copy()->addDays(90)])->certState());
        $this->assertSame('expired', $this->equipment(['certificate_expires_on' => $today->copy()->addDays(90), 'next_inspection_on' => $today->copy()->subDays(3)])->certState(), 'the earlier date decides');
    }

    public function test_readiness_checklist(): void
    {
        $admin = $this->person('department_admin');
        $p = $this->package();
        $r = app(PackageReadiness::class);
        $this->assertSame('blocked', $r->verdict($r->check($p)));

        foreach (['supervisor', 'operator', 'helper'] as $job) {
            PackageAssignment::create(['equipment_package_id' => $p->id, 'user_id' => $this->person($job)->id, 'job' => $job, 'starts_at' => now()->subDay(), 'reason' => 'x', 'approved_by' => $admin->id]);
        }
        app(StimulationEquipmentService::class)->attach($admin, $p, $this->equipment(['certificate_expires_on' => now()->addDays(200)]), now()->subDay(), null);
        $this->assertSame('attention', $r->verdict($r->check($p)), 'only the "not deployed" warning remains');

        app(StimulationEquipmentService::class)->attach($admin, $p, $this->equipment(['certificate_expires_on' => now()->subDay()]), now()->subDay(), null);
        $checks = collect($r->check($p))->keyBy(0);
        $this->assertSame('bad', $checks['Certificates & inspections'][1]);
        $this->assertSame('blocked', $r->verdict($r->check($p)));
    }

    public function test_pages_render_with_data(): void
    {
        $admin = $this->person('department_admin');
        $p = $this->package();
        $e = $this->equipment(['certificate_expires_on' => now()->addDays(5), 'capacity' => 10, 'capacity_unit' => 'bbl']);
        app(StimulationEquipmentService::class)->attach($admin, $p, $e, now()->subDay(), null);
        $this->actingAs($admin);
        $this->get('/stimulation')->assertOk()->assertSee($p->name)->assertSee($e->name);
        $this->get('/stimulation/equipment')->assertOk()->assertSee($e->code)->assertSee($p->name);
        $this->get("/stimulation/equipment/{$e->id}")->assertOk()->assertSee('Allocation history');
        $this->get("/stimulation/equipment/{$e->id}/edit")->assertOk();
        $this->get('/stimulation/packages')->assertOk()->assertSee($p->code);
        $this->get("/stimulation/packages/{$p->id}")->assertOk()->assertSee('Readiness')->assertSee($e->name);
        $this->get('/stimulation/equipment?cert=expiring')->assertOk()->assertSee($e->code);
        $this->get('/stimulation/equipment?cert=expired')->assertOk()->assertDontSee($e->code);
    }

    public function test_sidebar_entry_only_for_stimulation_people(): void
    {
        $this->actingAs($this->person('operator'))->get('/stimulation')->assertOk()->assertSee(route('stimulation.equipment.index'), false);
        $this->actingAs($this->person(null))->get('/my-work')->assertOk()->assertDontSee(route('stimulation.equipment.index'), false);
    }

    public function test_demo_seeder_is_repeatable(): void
    {
        $this->seed(StimulationDemoSeeder::class);
        $counts = [User::where('email', 'like', 'demo.stim.%')->count(), StimulationEquipment::count(), PackageStimulationEquipment::count(), PackageAssignment::count()];
        $this->seed(StimulationDemoSeeder::class);
        $this->assertSame($counts, [User::where('email', 'like', 'demo.stim.%')->count(), StimulationEquipment::count(), PackageStimulationEquipment::count(), PackageAssignment::count()]);
        $this->assertSame(5, $counts[0]);
        $sup = User::where('email', 'demo.stim.supervisor@example.invalid')->firstOrFail();
        $this->assertSame('supervisor', app(StimulationAccess::class)->level($sup));
        $this->actingAs($sup)->get('/stimulation/packages')->assertOk()->assertSee('Acid Spread 1');
    }
}
