<?php
// Run in the isolated fixture, then restore the scheduled match for subsequent tests.
$trainingCards=true;
if(!function_exists('getSetting')){function getSetting($key,$default=null){global $trainingCards;return $key==='friendly_cards_enabled'&&$trainingCards?'1':$default;}}
file_put_contents($fixture.'/training-cards','1');
file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','if(!function_exists("getSetting")){function getSetting($key,$default=null){return $key==="friendly_cards_enabled"&&is_file(PROJECT_PATH."/training-cards")?"1":$default;}}',FILE_APPEND);
$pdo->exec("UPDATE matches SET status='live',score_a=0,score_b=0 WHERE id=$matchId");
$eventState=friendlyEventAction($pdo,$matchId,['action'=>'player_event','revision'=>'0','player_id'=>'3','event_type'=>'goal','team_key'=>'team_1'],991);
trackingCheck((int)$eventState['score_b']===1&&(int)$eventState['score_a']===0,'Gol de jogador do Time 2 alterou lado errado');
try{friendlyEventAction($pdo,$matchId,['action'=>'player_event','revision'=>'0','player_id'=>'3','event_type'=>'goal'],991);throw new RuntimeException('Reenvio de evento duplicou gol');}catch(DomainException $e){}
$eventState=friendlyEventAction($pdo,$matchId,['action'=>'player_event','revision'=>'1','player_id'=>'1','event_type'=>'goal'],991);
$eventState=friendlyEventAction($pdo,$matchId,['action'=>'player_event','revision'=>'2','player_id'=>'5','event_type'=>'yellow_card'],991);
$eventState=friendlyEventAction($pdo,$matchId,['action'=>'player_event','revision'=>'3','player_id'=>'4','event_type'=>'red_card'],991);
trackingCheck((int)$eventState['yellow_cards_a']===1&&(int)$eventState['red_cards_b']===1&&(int)$eventState['red_cards_a']===0,'Cartoes nao respeitaram os dois times');
$events=friendlyEventRows($pdo,$matchId,false,true);trackingCheck(count($events)===4&&$events[0]['team_key']==='team_2','Historico nao inclui eventos dos dois lados');
file_put_contents($root.'/_deploy/football-training-live-events-preview.html',trackingRoute($routes.'partidas/index.php'));
$latest=(int)$events[0]['id'];$oldest=(int)$events[3]['id'];
try{friendlyEventAction($pdo,$matchId,['action'=>'undo_event','revision'=>'4','event_id'=>(string)$oldest],991);throw new RuntimeException('Desfez evento que nao era ultimo durante treino');}catch(DomainException $e){}
try{freeMatchAction($pdo,$matchId,['action'=>'save','revision'=>'4','score_a'=>'1','score_b'=>'0'],991);throw new RuntimeException('Reduziu placar abaixo dos gols do Time 2');}catch(DomainException $e){}
$eventState=friendlyEventAction($pdo,$matchId,['action'=>'undo_event','revision'=>'4','event_id'=>(string)$latest],991);
trackingCheck((int)$eventState['red_cards_b']===0&&(int)$eventState['yellow_cards_a']===1,'Desfazer Time 2 alterou outro contador');
$eventState=freeMatchAction($pdo,$matchId,['action'=>'close','revision'=>'5','score_a'=>'1','score_b'=>'1'],991);
try{freeMatchAction($pdo,$matchId,['action'=>'finalize_review','revision'=>'6','score_a'=>'1','score_b'=>'1','attendance_reviewed'=>'1','player_ids'=>[1,2,3,4]],991);throw new RuntimeException('Reserva com cartao foi omitido na conferencia');}catch(DomainException $e){}
try{freeMatchAction($pdo,$matchId,['action'=>'finalize_review','revision'=>'6','score_a'=>'1','score_b'=>'1','attendance_reviewed'=>'1','player_ids'=>[1,2,4,5]],991);throw new RuntimeException('Jogador do Time 2 com gol foi omitido na conferencia');}catch(DomainException $e){}
file_put_contents($root.'/_deploy/football-training-events-review-preview.html',trackingRoute($routes.'partidas/review.php',[],['id'=>$matchId]));
foreach(friendlyEventRows($pdo,$matchId,false,true)as$event)if(!$event['revoked_at'])$eventState=friendlyEventAction($pdo,$matchId,['action'=>'undo_event','revision'=>(string)$eventState['live_revision'],'event_id'=>(string)$event['id']],991);
trackingCheck((int)$eventState['score_a']===0&&(int)$eventState['score_b']===0&&(int)$eventState['yellow_cards_a']===0,'Conferencia nao corrigiu todos os eventos');
$pdo->exec("UPDATE matches SET status='scheduled',score_a=NULL,score_b=NULL,live_revision=0,preparation_state='draft',started_at=NULL,closed_at=NULL,review_source=NULL WHERE id=$matchId");
$trainingCards=false;unlink($fixture.'/training-cards');
