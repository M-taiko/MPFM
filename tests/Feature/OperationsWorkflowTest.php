<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\OperationTeam;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use App\Services\WellTestComparison;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperationsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
    }

    private function user(?string $role = null): User
    {
        $u = User::factory()->create();
        if ($role) {
            $u->assignRole(Role::findOrCreate($role, 'web'));
        }

        return $u;
    }

    private function supervisor(string $code = 'WELL_TESTING'): User
    {
        $u = $this->user();
        DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => Department::where('code', $code)->firstOrFail()->id, 'job' => 'supervisor']);

        return $u;
    }

    private function fixture(): array
    {
        $sup = $this->supervisor();
        $op = $this->user();
        $assistant = $this->user();
        $tag = 'QA-'.Str::uuid();
        $team = OperationTeam::create(['name' => 'Test team', 'department_id' => Department::where('code', 'WELL_TESTING')->firstOrFail()->id, 'supervisor_id' => $sup->id]);
        foreach ([[$op, 'operator'], [$assistant, 'assistant_operator']] as [$u,$job]) {
            $team->members()->create(['user_id' => $u->id, 'job' => $job, 'capabilities' => ['view', 'record', 'simulate', 'prepare_report', 'compare']]);
        }
        $field = OilField::create(['name' => 'QA field', 'code' => $tag, 'status' => 'active']);
        $tower = Tower::create(['name' => 'QA site', 'code' => $tag, 'oil_field_id' => $field->id, 'status' => 'active']);
        $string = OilString::create(['name' => 'QA well', 'code' => $tag, 'tower_id' => $tower->id, 'status' => 'active']);
        $vessel = TestVessel::create(['name' => 'QA unit', 'code' => $tag, 'status' => 'active', 'oil_field_id' => $field->id]);
        $request = TVTestRequest::create(['oil_field_id' => $field->id, 'tower_id' => $tower->id, 'test_vessel_id' => $vessel->id, 'requested_by_user_id' => $sup->id, 'test_date' => '2026-12-01', 'shift' => 'morning', 'status' => 'open']);
        $well = $request->wells()->create(['oil_string_id' => $string->id, 'supervisor_id' => $sup->id, 'team_id' => $team->id, 'operator_id' => $op->id, 'assistant_id' => $assistant->id, 'status' => 'pending']);

        return compact('sup', 'op', 'assistant', 'team', 'field', 'tower', 'string', 'vessel', 'request', 'well');
    }

    private function payload(?int $step = null, string $time = '2026-12-01 10:15:00'): array
    {
        return ['batch_id' => (string) Str::uuid(), 'source' => 'manual', 'choke_step_id' => $step, 'readings' => [['recorded_at' => $time, 'oil_rate' => 100, 'gas_rate' => 1, 'water_cut' => 10, 'pressure' => 200, 'temperature' => 100, 'gor' => null, 'notes' => null, 'api_gravity' => 35, 'bsw' => 11, 'gas_sg' => 0.7, 'water_sg' => 1.02]]];
    }

    private function save(array $f, array $payload)
    {
        return $this->postJson(route('tv_test_requests.readings.store', [$f['request'], $f['well']]), $payload);
    }

    public function test_department_jobs_are_independent_and_multi_department()
    {
        $u = $this->supervisor();
        $this->assertTrue($u->supervises('WELL_TESTING'));
        $this->assertFalse($u->supervises('MPFM'));
        DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => Department::where('code', 'MPFM')->first()->id, 'job' => 'supervisor']);
        $this->assertTrue($u->supervises('MPFM'));
        $this->assertTrue($u->hasRole('mpfm_supervisor'));
        $this->assertFalse($u->isStrictAdmin());
        $this->assertFalse($u->hasRole('admin'));
        $this->actingAs($u)->post(route('teams.appointment'), ['user_id' => $u->id, 'department_id' => Department::where('code', 'WELL_INTEGRITY')->first()->id, 'job' => 'supervisor'])->assertForbidden();
    }

    public function test_teams_scope_creation_release_and_permission_revocation()
    {
        $f = $this->fixture();
        $this->actingAs($f['sup'])->get(route('teams.index'))->assertRedirect(route('coordination.index', ['tab' => 'teams']));
        $other = $this->supervisor();
        $this->actingAs($other)->post(route('teams.member', $f['team']), ['user_id' => $this->user()->id, 'job' => 'operator', 'capabilities' => ['view']])->assertForbidden();
        $email = 'qa-'.Str::uuid().'@example.invalid';
        $this->actingAs($f['sup'])->post(route('teams.member', $f['team']), ['name' => 'QA new assistant', 'email' => $email, 'password' => 'Testing-Password-483', 'password_confirmation' => 'Testing-Password-483', 'job' => 'assistant_operator', 'capabilities' => ['view', 'record']])->assertSessionHasNoErrors()->assertRedirect();
        $new = User::where('email', $email)->firstOrFail();
        $this->assertTrue(password_verify('Testing-Password-483', $new->password));
        $this->assertSame(0, $new->roles()->count());
        $this->assertTrue($new->departmentCan('WELL_TESTING', 'record'));
        $this->assertFalse($new->departmentCan('MPFM', 'record'));
        $member = $new->teamMemberships()->first();
        $this->delete(route('teams.release', [$f['team'], $member]))->assertRedirect();
        $this->assertFalse($new->departmentCan('WELL_TESTING', 'record'));
        $this->post(route('teams.member', $f['team']), ['user_id' => $new->id, 'job' => 'operator', 'capabilities' => ['admin']])->assertSessionHasErrors('capabilities.0');
    }

    public function test_assigned_execution_blocks_other_operators_and_office_viewers()
    {
        $f = $this->fixture();
        $this->actingAs($this->user('operator'));
        $this->save($f, $this->payload())->assertForbidden();
        $this->actingAs($f['op']);
        $this->save($f, $this->payload())->assertCreated();
        $this->actingAs($f['assistant']);
        $this->save($f, $this->payload())->assertCreated();
        $this->actingAs($f['sup']);
        $this->save($f, $this->payload())->assertCreated();
        $this->actingAs($this->user('dsl'))->getJson(route('tv_test_requests.readings', $f['request']))->assertOk();
        $this->save($f, $this->payload())->assertForbidden();
    }

    public function test_active_work_blocks_release_and_reassignment_requires_team_members()
    {
        $f = $this->fixture();
        $member = $f['op']->teamMemberships()->first();
        $this->actingAs($f['sup'])->delete(route('teams.release', [$f['team'], $member]))->assertSessionHasErrors('release');
        $this->post(route('well_testing.assign', $f['well']), ['team_id' => $f['team']->id, 'operator_id' => $this->user()->id, 'reason' => 'replace'])->assertSessionHasErrors('operator_id');
        $this->post(route('well_testing.assign', $f['well']), ['reason' => 'Supervisor executes'])->assertSessionHasNoErrors();
        $this->delete(route('teams.release', [$f['team'], $member]))->assertSessionHasNoErrors();
        $this->actingAs($f['op']);
        $this->save($f, $this->payload())->assertForbidden();
    }

    public function test_choke_steps_reading_boundaries_and_simulation_snapshot()
    {
        $f = $this->fixture();
        $this->actingAs($f['sup']);
        foreach ([[16, '10:00', '10:15', '10:30', 100], [32, '11:00', '11:15', '11:30', 200]] as [$choke,$start,$time,$end,$oil]) {
            $this->post(route('well_testing.steps.store', $f['well']), ['label' => 'Step '.$choke, 'choke_64ths' => $choke, 'started_at' => '2026-12-01T'.$start])->assertSessionHasNoErrors();
            $step = $f['well']->chokeSteps()->latest('id')->firstOrFail();
            $bad = $this->payload($step->id, '2026-12-01 09:00:00');
            $this->save($f, $bad)->assertUnprocessable();
            $p = $this->payload($step->id, '2026-12-01 '.$time.':00');
            $p['readings'][0]['oil_rate'] = $oil;
            $this->save($f, $p)->assertCreated();
            $this->post(route('well_testing.steps.finish', [$f['well'], $step]), ['ended_at' => '2026-12-01T'.$end])->assertSessionHasNoErrors();
        }
        $this->post(route('well_testing.simulate', $f['well']), ['target' => 24])->assertSessionHasNoErrors();
        $scenario = $f['well']->simulations()->firstOrFail();
        $this->assertEquals(150, $scenario->results['estimates']['oil_rate']);
        $this->assertCount(2, $scenario->inputs['points']);
        $this->post(route('well_testing.simulate', $f['well']), ['target' => 48])->assertSessionHasErrors('target');
        $this->assertSame(2, $f['well']->readings()->count());
    }

    public function test_report_selected_readings_and_independent_review()
    {
        $f = $this->fixture();
        $this->actingAs($f['sup']);
        $this->save($f, $this->payload())->assertCreated();
        $ids = $f['well']->readings()->pluck('id')->all();
        $this->post(route('well_testing.report', $f['well']), ['reading_ids' => $ids])->assertSessionHasNoErrors();
        $report = $f['well']->fresh()->testVesselTest;
        $this->assertEquals(35, $report->api_gravity);
        $this->assertEquals(11, $report->bsw);
        $this->assertSame($ids, $report->reading_selection['ids']);
        $this->postJson(route('tv_tests.approve', $report))->assertForbidden();
        $foreign = $this->supervisor();
        $this->actingAs($foreign)->postJson(route('tv_tests.approve', $report))->assertForbidden();
        $this->postJson(route('tv_tests.reject', $report), ['review_notes' => 'Not this supervisor test'])->assertForbidden();
        $this->assertSame('submitted', $report->fresh()->status);
        $this->actingAs($f['sup'])->get(route('tv_tests.show', $report))->assertOk()->assertSee('An independent authorized reviewer')->assertDontSee('Approve report');
        $this->actingAs($this->user('job_officer'))->get(route('tv_tests.show', $report))->assertOk()->assertSee('Approve report')->assertSee('Return for revision');
        $this->actingAs($this->user('job_officer'))->post(route('tv_tests.approve', $report))->assertRedirect();
        $this->assertSame('approved', $report->fresh()->status);
        $this->assertSame('completed', $f['request']->fresh()->status);
    }

    public function test_unified_board_create_forms_and_workspace_render()
    {
        $f = $this->fixture();
        $this->actingAs($f['sup']);
        foreach (['well_testing.index', 'well_testing.create', 'coordination.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('well_testing.show', ['well' => $f['well']->id, 'overview' => 1]))->assertOk()->assertSee('Choke simulation calculator');
        $this->get(route('tv_test_requests.live', $f['request']))->assertOk()->assertSee('api_gravity');
        $package = EquipmentPackage::create(['department_id' => $f['team']->department_id, 'code' => 'CREATE-PKG', 'name' => 'Test package']);
        $package->assignments()->create(['user_id' => $f['sup']->id, 'job' => 'supervisor', 'starts_at' => '2026-12-01', 'approved_by' => $f['sup']->id, 'reason' => 'Test assignment']);
        $this->post(route('well_testing.store'), ['oil_field_id' => $f['field']->id, 'tower_id' => $f['tower']->id, 'oil_string_id' => $f['string']->id, 'equipment_package_id' => $package->id, 'test_time' => '10:00', 'test_date' => '2026-12-02', 'shift' => 'morning'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_comparison_normalization_missing_values_and_same_well_restriction()
    {
        $service = app(WellTestComparison::class);
        $values = $service->normalize(['oil_rate' => 1, 'gas_rate' => 1000, 'pressure' => 1, 'temperature' => 0, 'gor' => 1], 'metric');
        $this->assertEqualsWithDelta(6.28981, $values['oil_rate'], 0.00001);
        $this->assertEqualsWithDelta(0.0353147, $values['gas_rate'], 0.00001);
        $this->assertEquals(32, $values['temperature']);
        $rows = $service->compare(['oil_rate' => 100, 'water_cut' => 10], ['oil_rate' => 0]);
        $this->assertNull($rows['oil_rate']['percent']);
        $this->assertNull($rows['water_cut']['difference']);
        $f = $this->fixture();
        $this->actingAs($f['sup']);
        $this->save($f, $this->payload())->assertCreated();
        $this->post(route('well_testing.report', $f['well']), ['reading_ids' => $f['well']->readings()->pluck('id')->all()])->assertSessionHasNoErrors();
        $mpfm = MPFMTest::create(['user_id' => $f['sup']->id, 'oil_field_id' => $f['field']->id, 'tower_id' => $f['tower']->id, 'oil_string_id' => $f['string']->id, 'test_date' => '2026-12-01', 'shift' => 'morning', 'status' => 'approved', 'oil_rate' => 100, 'gas_rate' => 1, 'water_cut' => 10, 'pressure' => 200, 'temperature' => 100]);
        $this->get(route('well_testing.compare', $f['well']))->assertOk();
        $this->get(route('well_testing.compare', ['well' => $f['well']->id, 'mpfm_id' => $mpfm->id, 'units' => 'field', 'source' => 'report']))->assertOk()->assertSee('MPFM normalized');
        $other = $this->fixture();
        $this->actingAs($other['sup']);
        $this->getJson(route('well_testing.compare', ['well' => $other['well']->id, 'mpfm_id' => $mpfm->id, 'units' => 'field', 'source' => 'report']))->assertNotFound();
    }

    public function test_rejected_report_can_be_revised_without_losing_reading_provenance()
    {
        $f = $this->fixture();
        $this->actingAs($f['op']);
        $this->save($f, $this->payload())->assertCreated();
        $ids = $f['well']->readings()->pluck('id')->all();
        $this->post(route('well_testing.report', $f['well']), ['reading_ids' => $ids])->assertSessionHasNoErrors();
        $report = $f['well']->fresh()->testVesselTest;
        $this->actingAs($f['sup'])->post(route('tv_tests.reject', $report), ['review_notes' => 'Select stable readings'])->assertRedirect();
        $this->assertSame('rejected', $report->fresh()->status);
        $this->actingAs($f['op'])->post(route('well_testing.report', $f['well']), ['reading_ids' => $ids, 'notes' => 'Rechecked'])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $report->fresh()->status);
        $this->assertSame($report->id, $f['well']->fresh()->test_vessel_test_id);
        $this->assertDatabaseHas('operation_audits', ['subject_type' => 'well_test', 'subject_id' => $f['well']->id, 'event' => 'report.revised']);
    }

    public function test_report_directory_and_revision_actions_do_not_cross_supervisor_scope(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['op']);
        $this->save($f, $this->payload())->assertCreated();
        $this->post(route('well_testing.report', $f['well']), ['reading_ids' => $f['well']->readings()->pluck('id')->all()])->assertSessionHasNoErrors();
        $report = $f['well']->fresh()->testVesselTest;
        $foreign = $this->supervisor();
        $this->actingAs($foreign)->get(route('tv_tests.index'))->assertOk()->assertViewHas('stats', fn ($stats) => $stats['total'] === 0 && $stats['linked'] === 0 && (float) $stats['avgOil'] === 0.0 && (float) $stats['avgWc'] === 0.0 && $stats['vessels']->every(fn ($v) => $v['count'] === 0));
        $this->actingAs($foreign)->getJson(route('tv_tests.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->actingAs($this->user('job_officer'))->post(route('tv_tests.approve', $report))->assertRedirect();
        $this->actingAs($foreign)->post(route('reports.revise', ['well_test', $report->id]), ['reason' => 'Trying a foreign report revision'])->assertForbidden();
        $this->assertSame('approved', $report->fresh()->status);
    }

    public function test_invalid_hierarchy_and_supervisor_are_rejected()
    {
        $f = $this->fixture();
        $other = $this->fixture();
        $this->actingAs($f['sup']);
        $package = EquipmentPackage::create(['department_id' => $f['team']->department_id, 'code' => 'INVALID-PKG', 'name' => 'Test package']);
        $package->assignments()->create(['user_id' => $f['sup']->id, 'job' => 'supervisor', 'starts_at' => '2026-12-01', 'approved_by' => $f['sup']->id, 'reason' => 'Test assignment']);
        $base = ['oil_field_id' => $f['field']->id, 'tower_id' => $other['tower']->id, 'oil_string_id' => $f['string']->id, 'equipment_package_id' => $package->id, 'test_time' => '10:00', 'test_date' => '2026-12-02', 'shift' => 'morning'];
        $this->postJson(route('well_testing.store'), $base)->assertNotFound();
        $base['tower_id'] = $f['tower']->id;
        $base['supervisor_id'] = $f['op']->id;
        $this->postJson(route('well_testing.store'), $base)->assertUnprocessable();
    }

    public function test_excluded_readings_are_preserved_and_cannot_enter_a_report(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['sup']);
        $this->save($f, $this->payload())->assertCreated();
        $row = $f['well']->readings()->firstOrFail();
        $original = $row->oil_rate;
        $this->post(route('well_testing.reading.quality', [$f['well'], $row]), ['excluded' => 1, 'reason' => 'Unstable pressure interval'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($row->fresh()->excluded);
        $this->assertSame($original, $row->fresh()->oil_rate);
        $this->postJson(route('well_testing.report', $f['well']), ['reading_ids' => [$row->id]])->assertUnprocessable();
        $this->post(route('well_testing.reading.quality', [$f['well'], $row]), ['excluded' => 0, 'reason' => 'Instrument check completed'])->assertSessionHasNoErrors();
        $this->post(route('well_testing.report', $f['well']), ['reading_ids' => [$row->id]])->assertSessionHasNoErrors();
        $this->postJson(route('well_testing.reading.quality', [$f['well'], $row]), ['excluded' => 1, 'reason' => 'Changed after submission'])->assertStatus(409);
        $this->assertDatabaseHas('report_revisions', ['report_type' => 'well_test', 'report_id' => $f['well']->fresh()->test_vessel_test_id, 'decision' => 'submitted']);
    }

    public function test_comparison_snapshot_requires_conditions_and_keeps_source_values(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['sup']);
        $this->save($f, $this->payload())->assertCreated();
        $this->post(route('well_testing.report', $f['well']), ['reading_ids' => $f['well']->readings()->pluck('id')->all()])->assertSessionHasNoErrors();
        $test = MPFMTest::create(['user_id' => $f['sup']->id, 'oil_field_id' => $f['field']->id, 'tower_id' => $f['tower']->id, 'oil_string_id' => $f['string']->id, 'test_date' => '2026-12-01', 'shift' => 'morning', 'status' => 'approved', 'oil_rate' => 100]);
        $d = ['mpfm_id' => $test->id, 'source' => 'report', 'units' => 'field'];
        $this->postJson(route('well_testing.compare', $f['well']), $d)->assertUnprocessable();
        $this->post(route('well_testing.compare', $f['well']), $d + ['conditions_confirmed' => 1, 'conditions_note' => 'Same absolute pressure basis; tests on separate days.'])->assertSessionHasNoErrors()->assertRedirect();
        $saved = DB::table('well_test_comparison_snapshots')->first();
        $snapshot = json_decode($saved->snapshot, true);
        $this->assertEquals(100, $snapshot['mpfm_values']['oil_rate']);
        $test->update(['oil_rate' => 200]);
        $this->assertEquals(100, json_decode(DB::table('well_test_comparison_snapshots')->first()->snapshot, true)['mpfm_values']['oil_rate']);
    }

    public function test_directory_does_not_disclose_tests_assigned_to_another_team(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();
        $this->actingAs($f['op']);
        $this->get(route('well_testing.index'))->assertOk()->assertSee('WT-'.$f['well']->id)->assertDontSee('WT-'.$other['well']->id);
    }
}
