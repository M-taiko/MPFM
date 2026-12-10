<?php
namespace App\Domains\WellTesting\Services;
use Illuminate\Support\Collection;
class ReadingGroupAnalysis {
 public const FIELDS=['oil_rate'=>'B/D','gas_rate'=>'MMscf/d','water_cut'=>'%','pressure'=>'psia','temperature'=>'°F','gor'=>'scf/STB','api_gravity'=>'API','bsw'=>'%','gas_sg'=>'SG','water_sg'=>'SG'];
 public function calculate(Collection $rows):array {
  $metrics=[];
  foreach(self::FIELDS as $key=>$unit){$values=$rows->pluck($key)->filter(fn($v)=>$v!==null)->map(fn($v)=>(float)$v);$count=$values->count();$mean=$count?$values->avg():null;$sd=$count>1?sqrt($values->sum(fn($v)=>($v-$mean)**2)/($count-1)):null;
   $metrics[$key]=['unit'=>$unit,'count'=>$count,'mean'=>$mean===null?null:round($mean,4),'min'=>$count?$values->min():null,'max'=>$count?$values->max():null,'stddev'=>$sd===null?null:round($sd,4),'cv_percent'=>$sd!==null&&abs($mean)>0?round(100*$sd/abs($mean),2):null];
  }
  $groups=$rows->groupBy(fn($r)=>$r->choke_step_id ?? 'unlinked')->map(fn($group,$key)=>['step'=>$key,'count'=>$group->count(),'oil_mean'=>round($group->avg('oil_rate'),4),'gas_mean'=>round($group->avg('gas_rate'),4),'water_cut_mean'=>round($group->avg('water_cut'),4)])->values()->all();
  $warnings=[];if($rows->count()<3)$warnings[]='Fewer than three readings: limited evidence of stable conditions.';if(count($groups)>1)$warnings[]='This selection mixes choke steps. Use a single stable step for a representative operating point.';
  if($rows->pluck('recorded_at')->map(fn($t)=>(string)$t)->unique()->count()<$rows->count())$warnings[]='Some readings share the same measurement time.';
  foreach(['oil_rate','gas_rate','pressure'] as $key)if(($metrics[$key]['cv_percent']??0)>config('well_testing.results.variation_percent',5))$warnings[]=str_replace('_',' ',$key).' varies within this selection; review stability before submitting.';
  $snapshot=$rows->sortBy('id')->map(fn($r)=>array_merge(['id'=>$r->id,'recorded_at'=>(string)$r->recorded_at,'choke_step_id'=>$r->choke_step_id,'excluded'=>(bool)$r->excluded],$r->only(array_keys(self::FIELDS))))->values()->all();
  return ['method'=>'arithmetic_mean','count'=>$rows->count(),'from'=>$rows->min('recorded_at')?->toIso8601String(),'to'=>$rows->max('recorded_at')?->toIso8601String(),'metrics'=>$metrics,'groups'=>$groups,'warnings'=>$warnings,'hash'=>hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))];
 }
}
