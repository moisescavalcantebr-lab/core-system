<?php
declare(strict_types=1);
function classificationIsTraining(array $competition):bool{return ($competition['context']??'')==='internal'&&($competition['type']??'')==='training';}
function classificationTrainingKey(string $key):string{return ['group_name'=>'field_position','category'=>'field_position','score'=>'points','presence_points'=>'presences'][$key]??$key;}
function classificationTrainingTable(array $table,array $competition):array{
    if(!classificationIsTraining($competition)||($competition['status']??'')==='finished')return $table;
    $original=classificationDecodeFields($table['active_fields']??'[]');$fields=array_values(array_unique(array_map('classificationTrainingKey',$original)));
    if(array_intersect(['group_name','category','score','presence_points'],$original)&&!in_array('goals',$fields,true))$fields[]='goals';
    if(!in_array('name',$fields,true))array_unshift($fields,'name');
    if($fields!==$original)$table['active_fields']=json_encode($fields);$table['sort_field']=classificationTrainingKey($table['sort_field']??'points');return $table;
}
function classificationTrainingFields(array $competition):array{
    $fields=classificationAvailableFields();
    // Closed tables retain their original column meanings and stored values.
    if(($competition['status']??'')==='finished'){$archive=json_decode($competition['closed_snapshot']??'null',true)?:[];return is_array($archive['classification_fields']??null)?$archive['classification_fields']:$fields+['field_position'=>['label'=>'Posição do jogador','type'=>'text'],'goals'=>['label'=>'Gols registrados','type'=>'number']];}
    unset($fields['group_name'],$fields['category'],$fields['score'],$fields['presence_points']);
    $fields['position']['label']='Classificação';$fields['points']['label']='Pontos por resultado';
    $fields['played']['label']='Jogos disputados';$fields['presences']['label']='Participações confirmadas';
    $fields['goals_for']['label']='Gols da equipe nas participações';$fields['goals_against']['label']='Gols sofridos pela equipe nas participações';$fields['balance']['label']='Saldo da equipe nas participações';
    $fields['percent']['label']='Aproveitamento por resultado';$fields['attendance_percent']['label']='Frequência no treino (%)';$fields['last_presence']['label']='Última participação';
    $fields['yellow_cards']['label']='Amarelos do jogador';$fields['red_cards']['label']='Vermelhos do jogador';
    $fields['field_position']=['label'=>'Posição do jogador','type'=>'text'];$fields['goals']=['label'=>'Gols registrados','type'=>'number'];
    $order=['position','name','field_position','played','points','wins','draws','losses','percent','goals','yellow_cards','red_cards','presences','attendance_percent','last_presence','goals_for','goals_against','balance','notes'];
    return array_replace(array_fill_keys($order,[]),$fields);
}
function classificationTrainingCompare(array $a,array $b,string $sort,string $direction):int{
    $sort=classificationTrainingKey($sort);if($sort==='position'){$sort='points';$direction='desc';}
    $av=$a[$sort]??null;$bv=$b[$sort]??null;
    if($av===null&&$bv!==null)return 1;if($bv===null&&$av!==null)return -1;
    $result=is_numeric($av)&&is_numeric($bv)?(float)$av<=>(float)$bv:strcmp((string)$av,(string)$bv);
    return ($direction==='desc'?-$result:$result)?:((float)($b['points']??0)<=>(float)($a['points']??0))?:((float)($b['attendance_percent']??0)<=>(float)($a['attendance_percent']??0))?:strcmp($a['name']??'',$b['name']??'')?:((int)($a['player_id']??0)<=>(int)($b['player_id']??0));
}
