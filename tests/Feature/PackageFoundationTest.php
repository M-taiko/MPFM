<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\CoordinationGrant;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAttendance;
use App\Domains\Packages\Models\WorkdayPolicy;
use App\Domains\Packages\Services\PackageAccess;
use App\Domains\Packages\Services\PackageRoster;
use App\Domains\Packages\Services\WorkdayCalculator;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PackageFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['packages.enabled' => true]);
        Route::middleware('web')->group(base_path('routes/packages.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
    }

    private function fixture(): array
    {
        $department = Department::where('code', 'WELL_TESTING')->firstOrFail();
        $admin = User::factory()->create();
        $person = User::factory()->create();
        foreach ([[$admin, 'department_admin'], [$person, 'operator']] as [$u,$job]) {
            DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $department->id, 'job' => $job]);
        }
        $package = EquipmentPackage::create(['department_id' => $department->id, 'code' => 'PKG-A', 'name' => 'Test equipment package']);

        return compact('admin', 'person', 'department', 'package');
    }

    public function test_package_pages_render_and_workday_approval_preserves_policy(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin'])->get(route('packages.index'))->assertOk();
        $this->get(route('packages.show', [$f['package'], 'tab' => 'settings']))->assertOk()->assertSee('Department workday settings');
        $this->actingAs($f['person'])->get(route('packages.show', $f['package']))->assertForbidden();
        $a = app(PackageRoster::class)->assign($f['admin'], $f['package'], $f['person'], 'operator', Carbon::parse('2026-12-09 20:00:00'), Carbon::parse('2026-12-11 20:00:00'), 'Two full Dubai workdays');
        $policy = WorkdayPolicy::create(['department_id' => $f['department']->id, 'effective_on' => '2026-12-10', 'basis' => 'attendance', 'travel_factor' => 0.5, 'standby_factor' => 0, 'partial_day' => 'prorated', 'timezone' => 'Asia/Dubai', 'created_by' => $f['admin']->id]);
        PackageAttendance::create(['package_assignment_id' => $a->id, 'work_date' => '2026-12-10', 'category' => 'travel', 'fraction' => 1, 'recorded_by' => $f['admin']->id]);
        $calculator = app(WorkdayCalculator::class);
        $row = $calculator->approve($f['admin'], $a, '2026-12-10');
        $this->assertEquals(0.5, $row->days);
        $this->assertEquals('attendance', $row->calculation['basis']);
        $policy->update(['travel_factor' => 1]);
        $this->assertEquals(0.5, $row->fresh()->days);
    }

    public function test_same_day_transfer_can_approve_two_halves_without_double_counting(): void
    {
        $f = $this->fixture();
        $service = app(PackageRoster::class);
        $calculator = app(WorkdayCalculator::class);
        WorkdayPolicy::create(['department_id' => $f['department']->id, 'effective_on' => '2026-12-10', 'basis' => 'assignment', 'travel_factor' => 0, 'standby_factor' => 0, 'partial_day' => 'prorated', 'timezone' => 'Asia/Dubai', 'created_by' => $f['admin']->id]);
        $other = EquipmentPackage::create(['department_id' => $f['department']->id, 'code' => 'PKG-C', 'name' => 'Transfer destination']);
        $a = $service->assign($f['admin'], $f['package'], $f['person'], 'operator', Carbon::parse('2026-12-09 20:00:00'), Carbon::parse('2026-12-10 08:00:00'), 'Morning assignment');
        $b = $service->assign($f['admin'], $other, $f['person'], 'operator', Carbon::parse('2026-12-10 08:00:00'), Carbon::parse('2026-12-10 20:00:00'), 'Afternoon assignment');
        $this->assertEquals(0.5, $calculator->approve($f['admin'], $a, '2026-12-10')->days);
        $this->assertEquals(0.5, $calculator->approve($f['admin'], $b, '2026-12-10')->days);
    }

    public function test_department_admin_is_scoped_and_coordination_does_not_replace_job(): void
    {
        $f = $this->fixture();
        $access = app(PackageAccess::class);
        $this->assertTrue($access->admin($f['admin'], $f['department']->id));
        $this->assertFalse($access->admin($f['admin'], Department::where('code', 'MPFM')->value('id')));
        CoordinationGrant::create(['user_id' => $f['person']->id, 'department_id' => $f['department']->id, 'equipment_package_id' => $f['package']->id, 'capabilities' => ['request_crew'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'granted_by' => $f['admin']->id]);
        $this->assertTrue($access->allows($f['person'], $f['package'], 'request_crew'));
        $this->assertFalse($access->allows($f['person'], $f['package'], 'approve'));
        $this->assertFalse($access->delegated($f['person'], $f['department']->id, 'request_crew'));
        $this->assertSame('operator', $f['person']->appointments()->first()->job);
        $this->travel(2)->hours();
        $this->assertFalse($access->allows($f['person'], $f['package'], 'request_crew'));
    }

    public function test_overlapping_packages_are_rejected_but_adjacent_periods_are_allowed(): void
    {
        $f = $this->fixture();
        $service = app(PackageRoster::class);
        $start = Carbon::parse('2026-12-10 00:00:00');
        $end = $start->copy()->addDays(3);
        $service->assign($f['admin'], $f['package'], $f['person'], 'operator', $start, $end, 'Initial deployment');
        $other = EquipmentPackage::create(['department_id' => $f['department']->id, 'code' => 'PKG-B', 'name' => 'Second package']);
        try {
            $service->assign($f['admin'], $other, $f['person'], 'operator', $start->copy()->addDay(), null, 'Conflicting assignment');
            $this->fail('Overlap accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user_id', $e->errors());
        }
        $service->assign($f['admin'], $other, $f['person'], 'operator', $end, null, 'Adjacent deployment');
        $this->assertDatabaseCount('package_assignments', 2);
    }

    public function test_crew_request_requires_independent_review_and_is_applied_once(): void
    {
        $f = $this->fixture();
        $service = app(PackageRoster::class);
        $request = $service->request($f['admin'], $f['package'], ['user_id' => $f['person']->id, 'action' => 'add', 'job' => 'operator', 'effective_at' => now(), 'reason' => 'Requested crew addition']);
        try {
            $service->decide($f['admin'], $request, true, 'Approve');
            $this->fail('Self approval accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('request', $e->errors());
        }
        $reviewer = User::factory()->create();
        DepartmentAppointment::create(['user_id' => $reviewer->id, 'department_id' => $f['department']->id, 'job' => 'department_admin']);
        $service->decide($reviewer, $request, true, 'Availability verified');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseCount('package_assignments', 1);
        try {
            $service->decide($reviewer, $request, true, 'Repeat');
            $this->fail('Duplicate decision accepted');
        } catch (ValidationException $e) {
            $this->assertDatabaseCount('package_assignments', 1);
        }
    }
}
