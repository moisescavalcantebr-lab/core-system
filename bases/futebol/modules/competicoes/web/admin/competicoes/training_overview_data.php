<?php
if (!defined('PROJECT_PATH')) return;
$trainingLive=0;$trainingCanceled=0;
foreach($matches as$trainingGame){
    if($trainingGame['status']==='live')$trainingLive++;
    if($trainingGame['status']==='canceled')$trainingCanceled++;
}
$trainingParticipation=$pdo->prepare("SELECT COUNT(DISTINCT p.id) players,COUNT(*) appearances
 FROM matches m JOIN players p ON 1=1
 LEFT JOIN match_lineup l ON l.match_id=m.id AND l.player_id=p.id
 LEFT JOIN match_attendance a ON a.match_id=m.id AND a.player_id=p.id
 WHERE m.competition_id=? AND m.status='finished' AND m.score_a IS NOT NULL AND m.score_b IS NOT NULL
 AND (a.status='present' OR (a.id IS NULL AND l.lineup_team IN ('team_1','team_2'))) ");
$trainingParticipation->execute([$id]);$trainingParticipation=$trainingParticipation->fetch(PDO::FETCH_ASSOC);
$trainingPlayers=(int)$trainingParticipation['players'];$trainingAppearances=(int)$trainingParticipation['appearances'];
$trainingAverage=$finishedMatches?number_format($trainingAppearances/$finishedMatches,1,',','.'):'—';
// Use the saved classification configuration, including the archived one.
$trainingArchive=json_decode($competition['closed_snapshot']??'null',true)?:[];
if($competition['status']==='finished'&&is_array($trainingArchive['classification_config']??null))$classification=array_replace($classification?:[],$trainingArchive['classification_config']);
$trainingTableRows=$competition['status']==='finished'&&isset($trainingArchive['classification_rows'])?$trainingArchive['classification_rows']:$classificationRows;
if($classification){
    $classification=classificationTrainingTable($classification,$competition);
    $trainingSort=$classification['sort_field']??'points';$trainingDirection=$classification['sort_direction']??'desc';
    usort($trainingTableRows,static function($a,$b)use($trainingSort,$trainingDirection){$ad=json_decode($a['data_json'],true)?:[];$bd=json_decode($b['data_json'],true)?:[];$av=$trainingSort==='name'?$a['name']:($ad[$trainingSort]??null);$bv=$trainingSort==='name'?$b['name']:($bd[$trainingSort]??null);$cmp=is_numeric($av)&&is_numeric($bv)?(float)$av<=>(float)$bv:strcmp((string)$av,(string)$bv);return $trainingDirection==='desc'?-$cmp:$cmp;});
}
