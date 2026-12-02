<?php
declare(strict_types=1);
require_once __DIR__.'/lineup_helpers.php';
/** Reconcile only Meu Time selections; match lineups and financial records are separate. */
function teamConfigurationRosterPlan(array $roster,array $current,array $next):array{
 $plan=['removed'=>[],'retained'=>[]];
 if($current['team_type']===$next['team_type']&&(int)$current['starters_count']===(int)$next['starters_count']&&(int)$current['reserves_count']===(int)$next['reserves_count']&&json_decode((string)($current['custom_slots_json']??''),true)===json_decode((string)($next['custom_slots_json']??''),true))return $plan;
 $resolved=teamResolveFormationRoster($roster,$current);$oldSlots=teamFormationSlots($current);$newSlots=teamFormationSlots($next);$byCode=[];
 foreach($newSlots as$key=>$slot)$byCode[$slot['code']]=[$slot['group'],$slot['index']];
 $members=[];foreach($resolved['teams']as$key=>$formation)foreach($formation['players']as$member)$members[(int)$member['id']]=$member;
 $bankCounts=[];$occupied=[];$keys=(int)($next['formations_count']??1)===2?['time_1','time_2']:['time_1'];$limit=max(0,min(8,(int)$next['reserves_count']));
 foreach($roster as$row){
  if($row['status']!=='active')continue;
  $key=$row['team_key'];$place=null;$reserve=($row['selection_role']??'starter')==='reserve';
  if(in_array($key,$keys,true)){
   if($reserve){$bankCounts[$key]=($bankCounts[$key]??0)+1;if($bankCounts[$key]<=$limit)continue;}
   elseif(isset($members[(int)$row['id']])){
    $member=$members[(int)$row['id']];$code=$member['field_position_code']?:($oldSlots[$member['slot_group'].':'.$member['slot_index']]['code']??'');
    if(isset($byCode[$code])&&!isset($occupied[$key][$code])){$place=$byCode[$code];$occupied[$key][$code]=true;
     if($row['slot_group']!==$place[0]||(int)$row['slot_index']!==$place[1])$plan['retained'][]=['id'=>(int)$row['id'],'group'=>$place[0],'index'=>$place[1],'code'=>$code];
     continue;
    }
   }
  }
  $plan['removed'][]=['id'=>(int)$row['id'],'name'=>$row['player_name'],'team'=>teamFormationName($next,$key),'role'=>$reserve?'Banco':'Campo'];
 }
 return $plan;
}
