<?php
declare(strict_types=1);
require_once __DIR__.'/../meu_time/auto_helpers.php';

/** Fill only unoccupied saved slots; never change a previous selection. */
function matchAutoPlan(array $players,array $setup,array $existing,array $keys,int $benchLimit):array
{
    $slots=$assigned=$occupied=$fieldPlaces=$fieldOptions=$positions=[];$counts=$banks=[];
    foreach($setup['slots'] as$group=>$items)foreach($items as$index=>$slot)$slots[$group.':'.$index]=['group'=>$group,'index'=>(int)$index,'code'=>$slot['label']];
    foreach($keys as$key){$counts[$key]=$banks[$key]=0;$occupied[$key]=[];}
    foreach($existing as$row){$assigned[(int)$row['player_id']]=true;$key=$row['lineup_team']??'team_1';if(!isset($counts[$key]))continue;if($row['status']==='starter'){$counts[$key]++;$occupied[$key][$row['slot_group'].':'.$row['slot_index']]=true;}else $banks[$key]++;}
    foreach($keys as$key)foreach($slots as$slot=>$definition)if(!isset($occupied[$key][$slot]))$fieldPlaces[$key.'|'.$slot]=$definition+['team'=>$key,'role'=>'starter'];
    foreach($players as$player){$id=(int)$player['id'];$code=preg_replace('/\d+$/','',strtoupper(trim($player['position_code']??'')));if(isset($assigned[$id])||$code===''||str_starts_with($code,'RES'))continue;
        $positions[$id]=[];foreach($slots as$slot=>$definition)if($definition['code']===$code)$positions[$id][]=$slot;
        foreach($keys as$key)foreach($positions[$id]as$slot)if(isset($fieldPlaces[$key.'|'.$slot]))$fieldOptions[$id][]=$key.'|'.$slot;
    }
    $plan=[];foreach(teamAutoBalancedMatch($fieldOptions,$fieldPlaces,$counts,count($slots))as$id=>$place){$selection=$fieldPlaces[$place];$plan[$id]=$selection;$occupied[$selection['team']][$selection['group'].':'.$selection['index']]=true;}
    $benchPlaces=$benchOptions=[];
    foreach($keys as$key){if($banks[$key]>$benchLimit)throw new DomainException('Revise os reservas excedentes antes de autoescalar.');for($i=$banks[$key];$i<$benchLimit;$i++)$benchPlaces[$key.'|bank:'.$i]=['team'=>$key,'role'=>'reserve','group'=>null,'index'=>null];}
    foreach($positions as$id=>$candidates){if(isset($plan[$id])||!$candidates)continue;foreach($keys as$key){foreach($candidates as$slot)if(!isset($occupied[$key][$slot]))continue 2;foreach($benchPlaces as$place=>$definition)if($definition['team']===$key)$benchOptions[$id][]=$place;}}
    foreach(teamAutoBalancedMatch($benchOptions,$benchPlaces,$banks,$benchLimit)as$id=>$place)$plan[$id]=$benchPlaces[$place];
    return $plan;
}
