<?php
namespace Tests\Feature;

use App\Models\{Department,DepartmentAppointment,OperationTeam,User,OilField,Tower,OilString,TestVessel,TVTestRequest,TVChokeSimulation,MPFMTest,TestVesselTest};
use App\Services\{WellTestResults,WellTestReadingService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WellTestResultsTest extends TestCase
{
 use RefreshDatabase;
 private function fixture():array {
  $sup=User::factory()->create();$op=User::factory()->create();$department=Department::where('code','WELL_TESTING')->firstOrFail();
  DepartmentAppointment::create(['user_id'=>$sup->id,'department_id'=>$department->id,'job'=>'supervisor']);
  $team=OperationTeam::create(['name'=>'Result crew','department_id'=>$department->id,'supervisor_id'=>$sup->id]);
  $member=$team->members()->create(['user_id'=>$op->id,'job'=>'operator','capabilities'=>['view','record']]);
  $code=(string)Str::uuid();$field=OilField::create(['name'=>'Result field','code'=>$code,'status'=>'active']);$tower=Tower::create(['name'=>'Result site','code'=>$code,'oil_field_id'=>$field->id,'status'=>'active']);$string=OilString::create(['name'=>'Result well','code'=>$code,'tower_id'=>$tower->id,'status'=>'active']);$unit=TestVessel::create(['name'=>'Result unit','code'=>$code,'status'=>'active','oil_field_id'=>$field->id]);
  $parent=TVTestRequest::create(['oil_field_id'=>$field->id,'tower_id'=>$tower->id,'test_vessel_id'=>$unit->id,'requested_by_user_id'=>$sup->id,'test_date'=>'2026-12-01','shift'=>'morning','status'=>'open']);
  $well=$parent->wells()->create(['oil_string_id'=>$string->id,'supervisor_id'=>$sup->id,'operator_id'=>$op->id,'team_id'=>$team->id,'status'=>'pending']);$steps=[];
  foreach([16=>100,32=>200] as $choke=>$oil){$step=$well->chokeSteps()->create(['label'=>'Opening '.$choke,'choke_64ths'=>$choke,'started_at'=>'2026-12-01 04:00:00','ended_at'=>'2026-12-01 06:00:00','user_id'=>$sup->id]);$steps[]=$step;
   $rows=[];foreach([10,15,20] as $minute)$rows[]=['recorded_at'=>'2026-12-01 08:'.$minute.':00','oil_rate'=>$oil,'gas_rate'=>$oil/100,'water_cut'=>10,'pressure'=>200,'temperature'=>100,'gor'=>null];
   app(WellTestReadingService::class)->save($parent,$well,$op->id,['batch_id'=>(string)Str::uuid(),'source'=>'manual','choke_step_id'=>$step->id,'readings'=>$rows]);
  }
  $mpfm=MPFMTest::create(['user_id'=>$sup->id,'oil_field_id'=>$field->id,'tower_id'=>$tower->id,'oil_string_id'=>$string->id,'test_date'=>'2026-12-01','shift'=>'morning','status'=>'approved','oil_rate'=>100,'gas_rate'=>1,'water_cut'=>10,'bsw'=>9,'pressure'=>200,'temperature'=>100,'data_quality_score'=>92]);
  $scenario=$well->simulations()->create(['model'=>'linear_interpolation','user_id'=>$sup->id,'inputs'=>['points'=>[['choke_64ths'=>16,'oil_rate'=>100],['choke_64ths'=>32,'oil_rate'=>200]]],'results'=>['target_64ths'=>24,'estimates'=>['oil_rate'=>150,'gas_rate'=>1.5],'basis'=>'Saved interpolation']]);
  return compact('sup','op','member','field','tower','string','unit','parent','well','steps','mpfm','scenario');
 }
 public function test_results_keep_each_opening_separate_and_exclusions_out_of_averages():void {
  $f=$this->fixture();$one=$f['well']->readings()->where('choke_step_id',$f['steps'][0]->id)->first();$one->update(['oil_rate'=>9999,'excluded'=>true,'quality_reason'=>'QA suspect value']);
  $response=$this->actingAs($f['sup'])->get(route('well_testing.results',$f['well']))->assertOk()->assertSee('Actual choke measurements')->assertSee('Saved choke simulations');
  $sources=$response->viewData('stepSources');$this->assertEquals(100,$sources[0]['values']['oil_rate']);$this->assertEquals(200,$sources[1]['values']['oil_rate']);$this->assertEquals(2,$sources[0]['quality']['included']);$this->assertEquals(1,$sources[0]['quality']['excluded']);$this->assertEquals(0,$sources[0]['quality']['cv']);$this->assertContains('Limited sample count',$sources[0]['quality']['issues']);
  $quality=$response->viewData('quality');$this->assertNull($quality['cv']);$this->assertNotContains('Oil rate variation needs review',$quality['issues']);$this->assertEquals(0,$quality['optional']['api_gravity']);
 }
 public function test_comparison_requires_explicit_units_and_handles_zero_missing_and_percentage_points():void {
  $f=$this->fixture();$this->actingAs($f['sup']);
  $this->getJson(route('well_testing.results',['well'=>$f['well']->id,'mpfm_id'=>$f['mpfm']->id]))->assertUnprocessable();
  $f['mpfm']->update(['oil_rate'=>0,'water_cut'=>null]);
  $response=$this->get(route('well_testing.results',['well'=>$f['well']->id,'mpfm_id'=>$f['mpfm']->id,'units'=>'field','selection'=>'step:'.$f['steps'][0]->id]))->assertOk();$rows=$response->viewData('rows');$this->assertNull($rows['oil_rate']['percent']);$this->assertNull($rows['water_cut']['difference']);$this->assertEquals('percentage points',$rows['bsw']['delta_unit']);$this->assertFalse($rows['temperature']['percent_supported']);$this->assertEquals(9,$response->viewData('normalized')['bsw']);
  $this->assertEquals(150,$response->viewData('simSources')[0]['values']['oil_rate']);
 }
 public function test_record_only_operator_sees_results_but_cannot_query_mpfm_or_save_comparisons():void {
  $f=$this->fixture();$this->actingAs($f['op'])->get(route('well_testing.results',$f['well']))->assertOk()->assertDontSee('MPFM test · same well');
  $this->getJson(route('well_testing.results',['well'=>$f['well']->id,'mpfm_id'=>$f['mpfm']->id,'units'=>'field']))->assertForbidden();
  $this->getJson(route('well_testing.compare',$f['well']))->assertForbidden();
  $this->actingAs(User::factory()->create())->get(route('well_testing.results',$f['well']))->assertForbidden();
  $foreign=$this->fixture();$this->actingAs($f['sup'])->getJson(route('well_testing.results',['well'=>$f['well']->id,'selection'=>'step:'.$foreign['steps'][0]->id]))->assertNotFound();
  $this->getJson(route('well_testing.results',['well'=>$f['well']->id,'mpfm_id'=>$foreign['mpfm']->id,'units'=>'field']))->assertNotFound();
 }
 public function test_snapshot_preserves_selected_simulation_units_and_integrity():void {
  $f=$this->fixture();$payload=['mpfm_id'=>$f['mpfm']->id,'units'=>'field','selection'=>'simulation:'.$f['scenario']->id,'conditions_note'=>'Same well, different choke conditions documented.','conditions_confirmed'=>1];
  $this->actingAs($f['sup'])->post(route('well_testing.compare',$f['well']),$payload)->assertRedirect()->assertSessionHasNoErrors();$record=DB::table('well_test_comparison_snapshots')->first();$saved=json_decode($record->snapshot,true);
  $this->assertEquals(150,$saved['source_values']['oil_rate']);$this->assertEquals(100,$saved['mpfm_values']['oil_rate']);$this->assertEquals(50,$saved['comparison']['oil_rate']['percent']);$this->assertSame('simulation',$saved['source']);$this->assertSame(2,$saved['version']);
  $f['mpfm']->update(['oil_rate'=>200]);$this->assertEquals(100,json_decode(DB::table('well_test_comparison_snapshots')->first()->snapshot,true)['mpfm_values']['oil_rate']);
  DB::table('well_test_comparison_snapshots')->where('id',$record->id)->update(['snapshot'=>'{"source_basis":"Forged value"}']);
  $this->get(route('well_testing.results',$f['well']))->assertOk()->assertSee('INTEGRITY CHECK FAILED')->assertDontSee('Forged value');
 }
 public function test_historical_report_and_empty_sources_have_explicit_unavailable_states():void {
  $f=$this->fixture();$report=TestVesselTest::create(['user_id'=>$f['sup']->id,'oil_field_id'=>$f['field']->id,'tower_id'=>$f['tower']->id,'oil_string_id'=>$f['string']->id,'test_vessel_id'=>$f['unit']->id,'test_date'=>'2026-12-01','shift'=>'morning','status'=>'approved','oil_rate'=>123,'gas_rate'=>1,'water_cut'=>10,'pressure'=>200,'temperature'=>100]);
  $this->actingAs($f['sup'])->get(route('tv_tests.results',$report))->assertOk()->assertSee('This historical report has no linked reading session.')->assertViewHas('quality',null);
  $f['well']->update(['test_vessel_test_id'=>$report->id]);$report->update(['tv_test_request_well_id'=>$f['well']->id]);
  $this->get(route('tv_tests.results',$report))->assertRedirect(route('well_testing.results',$f['well']));
  $this->get(route('well_testing.results',['well'=>$f['well']->id,'reading_scope'=>'excluded']))->assertOk()->assertSee('No matching saved readings.');
  $empty=$f['well']->chokeSteps()->create(['label'=>'Not measured','choke_64ths'=>48,'started_at'=>'2026-12-01 07:00:00','user_id'=>$f['sup']->id]);
  $this->getJson(route('well_testing.results',['well'=>$f['well']->id,'selection'=>'step:'.$empty->id,'mpfm_id'=>$f['mpfm']->id,'units'=>'field']))->assertUnprocessable();
 }
}
