<?php
// Runs against the isolated tracking fixture. No project data is touched.
$autoRoute=$routes.'partidas/lineup_auto.php';
$autoPost=['_csrf'=>'test','id'=>$matchId,'action'=>'clear','target'=>'both'];
$beforeAuto=$pdo->query("SELECT * FROM match_lineup WHERE match_id=$matchId ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC);
trackingRoute($autoRoute,[...$autoPost,'_csrf'=>'invalid']);
trackingRoute($autoRoute,$autoPost,[],2);
trackingCheck($beforeAuto===$pdo->query("SELECT * FROM match_lineup WHERE match_id=$matchId ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC),'Autoacao sem permissao alterou escala');
matchAgendaAction($pdo,$matchId,'confirm');
$paid=$pdo->query("SELECT * FROM match_confirmations WHERE match_id=$matchId AND player_id=5")->fetch(PDO::FETCH_ASSOC);
$pdo->exec("UPDATE match_confirmations SET payment_status='paid' WHERE match_id=$matchId AND player_id=5");
trackingRoute($autoRoute,[...$autoPost,'target'=>'team_1']);
trackingCheck($pdo->query("SELECT preparation_state FROM matches WHERE id=$matchId")->fetchColumn()==='draft','Remover nao invalidou confirmacao');
trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$matchId AND lineup_team='team_2'")->fetchColumn()===2,'Limpeza do Time 1 removeu Time 2');
trackingCheck($pdo->query("SELECT payment_status FROM match_confirmations WHERE match_id=$matchId AND player_id=5")->fetchColumn()==='paid','Limpeza apagou pagamento');
trackingRoute($autoRoute,[...$autoPost,'action'=>'auto','target'=>'team_1']);
trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$matchId")->fetchColumn()===5,'Autoescalacao nao preencheu campo e banco');
trackingRoute($autoRoute,$autoPost);
$pdo->exec("UPDATE match_confirmations SET status='declined' WHERE match_id=$matchId AND player_id=5");
trackingRoute($autoRoute,[...$autoPost,'action'=>'auto']);
trackingCheck(!(int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$matchId AND player_id=5")->fetchColumn(),'Autoescalou jogador fora');
$distribution=$pdo->query("SELECT lineup_team,COUNT(*) n FROM match_lineup WHERE match_id=$matchId AND status='starter' GROUP BY lineup_team ORDER BY lineup_team")->fetchAll(PDO::FETCH_ASSOC);
trackingCheck(count($distribution)===2&&(int)$distribution[0]['n']===2&&(int)$distribution[1]['n']===2,'Autoescalacao dos dois times nao ficou equilibrada');
$again=$pdo->query("SELECT * FROM match_lineup WHERE match_id=$matchId ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC);
trackingRoute($autoRoute,[...$autoPost,'action'=>'auto']);
trackingCheck($again===$pdo->query("SELECT * FROM match_lineup WHERE match_id=$matchId ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC),'Autoescalar repetido substituiu escolhas');
$pdo->exec("UPDATE matches SET status='live' WHERE id=$matchId");
trackingRoute($autoRoute,$autoPost);
trackingCheck($again===$pdo->query("SELECT * FROM match_lineup WHERE match_id=$matchId ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC),'Limpou escala iniciada');
$pdo->exec("UPDATE matches SET status='scheduled' WHERE id=$matchId;UPDATE match_confirmations SET status='confirmed',payment_status='not_required' WHERE match_id=$matchId AND player_id=5");
// The same endpoint fills external friendly/championship using only their saved field.
foreach(['friendly','championship']as$kind){
    $pdo->prepare("INSERT INTO competitions(name,context,type,status) VALUES(?,'external',?,'active')")->execute(['Auto '.$kind,$kind]);$autoCompetition=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status,preparation_state,lineup_snapshot_at,field_type_snapshot,field_slots_snapshot_json) VALUES(?,'Meu Time','Outro','scheduled','draft',NOW(),'custom',?)")->execute([$autoCompetition,'{"GO":1,"CA1":1}']);$autoGame=(int)$pdo->lastInsertId();
    trackingRoute($autoRoute,[...$autoPost,'id'=>$autoGame,'action'=>'auto','target'=>'team_1']);
    trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$autoGame AND status='starter'")->fetchColumn()===2,'Autoescalar externo falhou: '.$kind);
    trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$autoGame AND status='reserve'")->fetchColumn()===1,'Banco externo ignorou limite: '.$kind);
    $saved=$pdo->query("SELECT * FROM match_lineup WHERE match_id=$autoGame ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC);
    trackingRoute($autoRoute,[...$autoPost,'id'=>$autoGame,'target'=>'both']);
    trackingCheck($saved===$pdo->query("SELECT * FROM match_lineup WHERE match_id=$autoGame ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC),'Externo aceitou segundo time');
    file_put_contents($root.'/_deploy/football-auto-'.$kind.'-preview.html',trackingRoute($routes.'partidas/lineup.php',[],['id'=>$autoGame]));
    trackingRoute($autoRoute,[...$autoPost,'id'=>$autoGame,'target'=>'team_1']);
    trackingCheck(!(int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$autoGame")->fetchColumn(),'Nao limpou externo');
    $pdo->exec("UPDATE matches SET status='canceled',preparation_state='none' WHERE id=$autoGame;UPDATE competitions SET status='canceled' WHERE id=$autoCompetition");
}
// Check exact positions and odd player counts using the pure planner.
require_once $routes.'partidas/lineup_auto_helpers.php';
$autoSetup=matchLineupFieldSetup('custom','{"GO":1,"CA1":1}');
$autoPlayers=[['id'=>11,'position_code'=>'GO1'],['id'=>12,'position_code'=>'GO2'],['id'=>13,'position_code'=>'CA1'],['id'=>14,'position_code'=>'LE1'],['id'=>15,'position_code'=>'RES'],['id'=>16,'position_code'=>null]];
$autoPlan=matchAutoPlan($autoPlayers,$autoSetup,[],['team_1','team_2'],2);
trackingCheck(count($autoPlan)===2&&!isset($autoPlan[14],$autoPlan[15],$autoPlan[16]),'Plano preencheu posicao inexistente ou distribuiu quantidade desigual');
trackingCheck(count(array_filter($autoPlan,fn($row)=>$row['team']==='team_1'))===1,'Plano incompleto nao equilibrou times');
trackingCheck($rosterBefore===$pdo->query('SELECT * FROM team_roster ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC),'Autoescalar partida alterou Meu Time');
// Restore the original fixture's selections for the remaining lifecycle checks.
matchAgendaAction($pdo,$matchId,'refresh');
trackingRoute($routes.'partidas/lineup_store.php',['_csrf'=>'test','player_id'=>5,'selection'=>'reserve','lineup_team'=>'team_1'],['id'=>$matchId]);
$lineup=$pdo->query("SELECT * FROM match_lineup WHERE match_id=$matchId ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC);$match=$pdo->query("SELECT * FROM matches WHERE id=$matchId")->fetch(PDO::FETCH_ASSOC);
