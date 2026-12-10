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

class WellTestCompletionTest extends TestCase {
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


 private function saveRows(array $f):array {
  $this->actingAs($f['crew']['operator']);
  $rows=[];foreach([0,100,200] as $i=>$oil)$rows[]=['recorded_at'=>'2026-12-10 11:0'.$i.':00','oil_rate'=>$oil,'gas_rate'=>1,'water_cut'=>20,'pressure'=>200,'temperature'=>100,'api_gravity'=>$i===0?35:null];
  $this->postJson(route('tv_test_requests.readings.store',[$f['request'],$f['well']]),['batch_id'=>(string)Str::uuid(),'source'=>'manual','readings'=>$rows])->assertCreated();
  return $f['well']->readings()->pluck('id')->all();
 }
 public function test_finish_analyze_submit_notify_and_department_admin_approval():void {
  $f=$this->setupPackage();$ids=$this->saveRows($f);$well=$f['well'];
  $admin=User::factory()->create();DepartmentAppointment::create(['user_id'=>$admin->id,'department_id'=>$f['package']->department_id,'job'=>'department_admin']);
  $step=$well->chokeSteps()->create(['user_id'=>$f['crew']['operator']->id,'label'=>'Active step','choke_64ths'=>16,'started_at'=>now()->subHour()]);
  $this->postJson(route('well_testing.finish',$well))->assertOk()->assertJsonPath('open_tab','report');
  $this->postJson(route('well_testing.finish',$well))->assertOk();$this->assertNotNull($well->fresh()->measurements_finished_at);$this->assertNotNull($step->fresh()->ended_at);
  $this->assertSame(1,DB::table('operation_audits')->where('event','test.measurements_finished')->count());
  $this->postJson(route('well_testing.begin',$well))->assertForbidden();
  $this->postJson(route('tv_test_requests.readings.store',[$f['request'],$well]),['batch_id'=>(string)Str::uuid(),'source'=>'manual','readings'=>[['recorded_at'=>'2026-12-10 11:59:00','oil_rate'=>300,'gas_rate'=>1,'water_cut'=>20,'pressure'=>200,'temperature'=>100]]])->assertForbidden();
  $analysis=$this->postJson(route('well_testing.analyze',$well),['reading_ids'=>$ids])->assertOk()->assertJsonPath('analysis.metrics.oil_rate.mean',100)->assertJsonPath('analysis.metrics.oil_rate.min',0)->assertJsonPath('analysis.metrics.oil_rate.stddev',100)->assertJsonPath('analysis.metrics.api_gravity.count',1)->json('analysis');
  $this->postJson(route('well_testing.report',$well),['reading_ids'=>$ids,'analysis_hash'=>$analysis['hash'],'notes'=>'Stable group reviewed'])->assertOk();
  $report=$well->fresh()->testVesselTest;$this->assertEquals(100,$report->oil_rate);$this->assertSame(3,$report->reading_selection['analysis']['count']);
  foreach([$admin,$f['crew']['supervisor']] as $recipient){$notice=$recipient->notifications()->where('data','like','%awaiting approval%')->first();$this->assertNotNull($notice);$this->assertStringContainsString('tab=report',$notice->data['url']);}
  $this->postJson(route('tv_tests.approve',$report))->assertForbidden();
  $this->actingAs($admin)->getJson(route('tv_test_requests.readings',[$f['request'],'well'=>$well->id]))->assertJsonPath('workspace.report.can_review',true);
  $this->postJson(route('tv_tests.approve',$report))->assertOk();$this->assertSame('approved',$report->fresh()->status);$this->assertSame('completed',$f['request']->fresh()->status);
 }
 public function test_empty_finish_exclusions_stale_preview_and_foreign_selection():void {
  $f=$this->setupPackage();$well=$f['well'];$this->actingAs($f['crew']['helper'])->postJson(route('well_testing.finish',$well))->assertForbidden();
  $this->actingAs($f['crew']['operator'])->postJson(route('well_testing.finish',$well))->assertUnprocessable();$ids=$this->saveRows($f);
  $this->postJson(route('well_testing.analyze',$well),['reading_ids'=>[999999]])->assertUnprocessable();
  $analysis=$this->postJson(route('well_testing.analyze',$well),['reading_ids'=>$ids])->assertOk()->json('analysis');
  $this->postJson(route('well_testing.report',$well),['reading_ids'=>$ids,'analysis_hash'=>$analysis['hash']])->assertUnprocessable();
  $this->postJson(route('well_testing.finish',$well))->assertOk();
  $well->readings()->whereKey($ids[0])->update(['oil_rate'=>50]);
  $this->postJson(route('well_testing.report',$well),['reading_ids'=>$ids,'analysis_hash'=>$analysis['hash']])->assertConflict();$this->assertDatabaseCount('test_vessel_tests',0);
  $well->readings()->whereKey($ids[0])->update(['excluded'=>true]);
  $this->postJson(route('well_testing.analyze',$well),['reading_ids'=>$ids])->assertUnprocessable();
  $remaining=array_slice($ids,1);$analysis=$this->postJson(route('well_testing.analyze',$well),['reading_ids'=>$remaining])->assertOk()->assertJsonPath('analysis.metrics.oil_rate.mean',150)->json('analysis');
  $this->postJson(route('well_testing.report',$well),['reading_ids'=>$remaining,'analysis_hash'=>$analysis['hash']])->assertOk();$report=$well->fresh()->testVesselTest;
  $this->actingAs($f['crew']['supervisor'])->postJson(route('tv_tests.reject',$report),['review_notes'=>'Review stable interval'])->assertOk();
  $this->actingAs($f['crew']['operator'])->getJson(route('tv_test_requests.readings',[$f['request'],'well'=>$well->id]))->assertJsonPath('workspace.can_report',true)->assertJsonPath('workspace.report.review_notes','Review stable interval');
 }
}
