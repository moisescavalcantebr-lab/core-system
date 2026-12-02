<?php
// Dedicated cases in the disposable lifecycle database.
if(!defined('PROJECT_PATH'))define('PROJECT_PATH',$fixture);
$project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];file_put_contents($fixture.'/test-plan','Plano Start');
$pdo->exec("UPDATE matches SET preparation_state='none' WHERE status='scheduled'; UPDATE team_profile SET formations_count=2,reserves_count=1,team_type='custom',starters_count=2,custom_slots_json='{\"GO\":1,\"CA1\":1}' WHERE id=1; UPDATE players SET status='active' WHERE id BETWEEN 1 AND 5");
$rosterSnapshot=$pdo->query('SELECT * FROM team_roster ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$eligibilityFriendly=$insert(1,$future->modify('+30 days'));$eligibilityTraining=$insert(3,$future->modify('+31 days'));
$idsFor=static function(int $id)use($pdo):array{return array_map('intval',$pdo->query("SELECT player_id FROM match_lineup WHERE match_id=$id ORDER BY player_id")->fetchAll(PDO::FETCH_COLUMN));};
foreach([$eligibilityFriendly,$eligibilityTraining]as$game){
 trackingCheck(!matchLineupConfirmedOnly($pdo,$game),'Filtro sem uso de confirmacao iniciou ativo');
 matchAvailabilityConfigure($pdo,$game,true,'',991);matchAvailabilityConfigure($pdo,$game,false,'',991);trackingCheck(matchLineupConfirmedOnly($pdo,$game),'Fechar respostas desativou filtro');matchAvailabilityConfigure($pdo,$game,true,'',991);trackingCheck(matchLineupConfirmedOnly($pdo,$game),'Abrir respostas nao ativou filtro automatico');
 foreach([1=>'confirmed',2=>'declined',4=>'confirmed',5=>'confirmed']as$player=>$status)matchAvailabilityWrite($pdo,$game,$player,$status,991,'admin');
 matchAgendaAction($pdo,$game,'prepare');
}
trackingCheck($idsFor($eligibilityFriendly)===[1,5],'Importacao do amistoso incluiu quem nao confirmou Vai');
trackingCheck($idsFor($eligibilityTraining)===[1,4,5],'Importacao do treino ignorou filtro por time');
$friendlyPage=trackingRoute($routes.'partidas/lineup.php',[],['id'=>$eligibilityFriendly]);
trackingCheck(str_contains($friendlyPage,'Sem resposta')&&str_contains($friendlyPage,'Não vai')&&str_contains($friendlyPage,'Somente quem confirmou Vai'),'Grupos de presenca ou filtro ausentes');
file_put_contents($root.'/_deploy/lineup-confirmed-friendly-preview.html',$friendlyPage);
file_put_contents($root.'/_deploy/lineup-confirmed-training-preview.html',trackingRoute($routes.'partidas/lineup.php',[],['id'=>$eligibilityTraining]));
$blocked=trackingRoute($routes.'partidas/lineup_store.php',['_csrf'=>'test','player_id'=>3,'selection'=>'starter'],['id'=>$eligibilityFriendly]);trackingCheck(str_contains($blocked,'Registre Vai')&&$idsFor($eligibilityFriendly)===[1,5],'POST manual contornou filtro');
$legacyBlocked=trackingRoute($routes.'partidas/lineup_presence.php',['_csrf'=>'test','player_id'=>3,'presence'=>'confirmed'],['id'=>$eligibilityFriendly]);trackingCheck(str_contains($legacyBlocked,'Registre Vai')&&$idsFor($eligibilityFriendly)===[1,5],'Acao antiga contornou filtro');
$pdo->exec("UPDATE match_confirmations SET payment_status='pending',finance_entry_id=999 WHERE match_id=$eligibilityFriendly AND player_id=5");
$financialBefore=$pdo->query("SELECT payment_status,finance_entry_id FROM match_confirmations WHERE match_id=$eligibilityFriendly AND player_id=5")->fetch(PDO::FETCH_ASSOC);
$pdo->exec("INSERT INTO match_confirmations(match_id,player_id,status,payment_status) VALUES($eligibilityFriendly,4,'declined','not_required') ON DUPLICATE KEY UPDATE status='declined'");
$auto=['_csrf'=>'test','id'=>$eligibilityFriendly,'action'=>'auto','target'=>'team_1'];trackingRoute($routes.'partidas/lineup_auto.php',$auto);
trackingCheck($idsFor($eligibilityFriendly)===[1,4,5],'Autoescalacao ignorou Vai ou bloqueou pendencia financeira');
trackingCheck($financialBefore===$pdo->query("SELECT payment_status,finance_entry_id FROM match_confirmations WHERE match_id=$eligibilityFriendly AND player_id=5")->fetch(PDO::FETCH_ASSOC),'Auto alterou financeiro');
$selectedBefore=$pdo->query("SELECT * FROM match_lineup WHERE match_id=$eligibilityFriendly ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
matchAvailabilityWrite($pdo,$eligibilityFriendly,4,'declined',991,'admin');
trackingCheck($selectedBefore===$pdo->query("SELECT * FROM match_lineup WHERE match_id=$eligibilityFriendly ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),'Nao vou removeu escalado automaticamente');
$warningPage=trackingRoute($routes.'partidas/lineup.php',[],['id'=>$eligibilityFriendly]);trackingCheck(str_contains($warningPage,'lineup-presence-warning')&&str_contains($warningPage,'Atleta 4'),'Escalado sem Vai nao gerou aviso');file_put_contents($root.'/_deploy/lineup-confirmed-warning-preview.html',$warningPage);
$filter=['_csrf'=>'test','id'=>$eligibilityFriendly,'confirmed_only'=>'0'];
trackingRoute($routes.'partidas/lineup_filter.php',[...$filter,'_csrf'=>'invalid']);trackingRoute($routes.'partidas/lineup_filter.php',$filter,[],2);trackingCheck(matchLineupConfirmedOnly($pdo,$eligibilityFriendly),'Filtro ignorou CSRF ou permissao');
trackingRoute($routes.'partidas/lineup_filter.php',$filter);trackingCheck(!matchLineupConfirmedOnly($pdo,$eligibilityFriendly),'Nao salvou escolha de todo elenco');trackingCheck($selectedBefore===$pdo->query("SELECT * FROM match_lineup WHERE match_id=$eligibilityFriendly ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),'Trocar filtro alterou escolhas');
trackingRoute($routes.'partidas/lineup_auto.php',[...$auto,'action'=>'clear']);
trackingRoute($routes.'partidas/lineup_store.php',['_csrf'=>'test','player_id'=>3,'selection'=>'starter'],['id'=>$eligibilityFriendly]);trackingCheck($idsFor($eligibilityFriendly)===[3],'Todo elenco nao permitiu escolha administrativa');
trackingRoute($routes.'partidas/lineup_filter.php',[...$filter,'confirmed_only'=>'1']);trackingCheck(matchLineupConfirmedOnly($pdo,$eligibilityFriendly)&&$idsFor($eligibilityFriendly)===[3],'Ativar filtro removeu escolha existente');
matchAgendaAction($pdo,$eligibilityFriendly,'refresh');trackingCheck($idsFor($eligibilityFriendly)===[1,5],'Atualizar Meu Time nao respeitou filtro');
matchAgendaAction($pdo,$eligibilityTraining,'refresh');trackingCheck($idsFor($eligibilityTraining)===[1,4,5],'Atualizar treino nao respeitou filtro');
matchLineupEnsureSchema($pdo,false);matchLineupEnsureSchema($pdo,false);trackingCheck(matchLineupConfirmedOnly($pdo,$eligibilityFriendly),'Reaplicar schema apagou filtro');
$pdo->exec("UPDATE matches SET status='finished' WHERE id=$eligibilityFriendly");trackingRoute($routes.'partidas/lineup_filter.php',$filter);trackingCheck(matchLineupConfirmedOnly($pdo,$eligibilityFriendly),'Partida encerrada aceitou filtro');
trackingCheck($rosterSnapshot===$pdo->query('SELECT * FROM team_roster ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Filtro da partida alterou Meu Time');
echo "PASS: filtro Vai por partida, padrao contextual, importacao amistoso/treino, auto, POST manual e legado, financeiro independente, avisos sem remocao, CSRF/permissoes e preservacao de Meu Time.\n";
