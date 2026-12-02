<?php
declare(strict_types=1);
function friendlyEventsEnabled(array $match):bool{return !matchAgendaFree()&&(matchAgendaChampionship($match)||matchAgendaTraining($match));}
function friendlyEventHistoryAvailable(PDO $pdo,array $match):bool{if(matchAgendaFree())return false;$q=$pdo->prepare('SELECT COUNT(*) FROM live_match_events WHERE match_id=?');$q->execute([$match['id']]);return (int)$q->fetchColumn()>0;}
function friendlyCardsEnabled(array $match=[]):bool{
    if(matchAgendaFree())return false;
    if(matchAgendaChampionship($match))return (int)($match['competition_cards_enabled']??0)===1;
    return function_exists('getSetting')&&getSetting('friendly_cards_enabled','0')==='1';
}
function friendlyEventEnsureSchema(PDO $pdo):void{
    $competitionColumns=$pdo->query('SHOW COLUMNS FROM competitions')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('cards_enabled',$competitionColumns,true))$pdo->exec('ALTER TABLE competitions ADD COLUMN cards_enabled TINYINT(1) NULL DEFAULT NULL');
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS live_match_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    event_type ENUM('goal','yellow_card','red_card') NOT NULL DEFAULT 'goal',
    team_key ENUM('team_1','team_2') NOT NULL DEFAULT 'team_1',
    event_minute INT NULL,
    notes TEXT NULL,
    created_by_user_id INT NULL,
    revoked_at DATETIME NULL,
    revoked_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_live_match_events_match (match_id),
    INDEX idx_live_match_events_player (player_id),
    INDEX idx_live_match_events_type (event_type),
    INDEX idx_live_match_events_team (team_key),
    INDEX idx_live_match_events_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL
    );

    $columns=$pdo->query('SHOW COLUMNS FROM live_match_events')->fetchAll(PDO::FETCH_COLUMN);
    $type=$pdo->query("SHOW COLUMNS FROM live_match_events LIKE 'event_type'")->fetch(PDO::FETCH_ASSOC)['Type'];
    if(!str_contains($type,"'yellow_card'")||!str_contains($type,"'red_card'"))$pdo->exec("ALTER TABLE live_match_events MODIFY event_type ENUM('goal','yellow_card','red_card') NOT NULL DEFAULT 'goal'");
    foreach(['revoked_at'=>'DATETIME NULL','revoked_by_user_id'=>'INT NULL']as$column=>$definition)if(!in_array($column,$columns,true))$pdo->exec('ALTER TABLE live_match_events ADD COLUMN '.$column.' '.$definition);
}
function friendlyEventRows(PDO $pdo,int $id,bool $latestOnly=false,bool $bothTeams=false):array{
    $tail=$latestOnly?' AND e.revoked_at IS NULL ORDER BY e.id DESC LIMIT 1':' ORDER BY e.id DESC LIMIT 100';
    $side=$bothTeams?'':" AND e.team_key='team_1'";
    $q=$pdo->prepare("SELECT e.id,e.player_id,e.team_key,e.event_type,e.revoked_at,e.created_at,CASE WHEN e.team_key='team_2' THEN m.participant_b ELSE m.participant_a END AS team_name,COALESCE(NULLIF(p.nickname,''),p.name) AS player_name FROM live_match_events e LEFT JOIN players p ON p.id=e.player_id JOIN matches m ON m.id=e.match_id WHERE e.match_id=? {$side} {$tail}");$q->execute([$id]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function friendlyEventValidateScore(PDO $pdo,array $match,int $score,?int $scoreB=null):void{
    if(!friendlyEventHistoryAvailable($pdo,$match))return;
    $q=$pdo->prepare("SELECT COUNT(*) FROM live_match_events WHERE match_id=? AND team_key='team_1' AND event_type='goal' AND revoked_at IS NULL");$q->execute([$match['id']]);
    if($score<(int)$q->fetchColumn())throw new DomainException('O placar nao pode ser menor que os gols por jogador. Desfaça os eventos incorretos antes de corrigir.');
    if(matchAgendaTraining($match)){$q=$pdo->prepare("SELECT COUNT(*) FROM live_match_events WHERE match_id=? AND team_key='team_2' AND event_type='goal' AND revoked_at IS NULL");$q->execute([$match['id']]);if(($scoreB??(int)($match['score_b']??0))<(int)$q->fetchColumn())throw new DomainException('Confira os gols por jogador do Time 2 antes de reduzir seu placar.');}
}
function friendlyEventValidatePlayers(PDO $pdo,array $match,array $selected):void{
    if(!friendlyEventHistoryAvailable($pdo,$match))return;
    $side=matchAgendaTraining($match)?'':" AND team_key='team_1'";
    $q=$pdo->prepare("SELECT DISTINCT player_id FROM live_match_events WHERE match_id=? {$side} AND revoked_at IS NULL");$q->execute([$match['id']]);
    foreach($q->fetchAll(PDO::FETCH_COLUMN)as$id)if(!isset($selected[(int)$id]))throw new DomainException('Um jogador com gol ou cartao registrado precisa constar entre os participantes. Confira ou desfaça o evento incorreto.');
}
function friendlyEventAction(PDO $pdo,int $id,array $input,int $actor):array{
    if($actor<=0)throw new DomainException('Responsavel invalido.');$action=(string)($input['action']??'');
    if(!in_array($action,['player_event','undo_event'],true))throw new DomainException('Acao invalida.');
    matchAgendaLock($pdo);
    try{
        $match=matchAgendaGet($pdo,$id,true);
        if(!$match||($action==='undo_event'?!friendlyEventHistoryAvailable($pdo,$match):!friendlyEventsEnabled($match)))throw new DomainException('O Amistoso usa somente placar. Eventos por jogador nao estao disponiveis.');
        if(!in_array($match['status'],$action==='undo_event'?['live','review']:['live'],true))throw new DomainException('Esta partida nao permite registrar ou desfazer eventos.');
        if(!isset($input['revision'])||!ctype_digit((string)$input['revision'])||(int)$input['revision']!==(int)$match['live_revision'])throw new DomainException('A partida mudou. Reabra antes de repetir a acao.');
        $counters=['goal'=>'score_a','yellow_card'=>'yellow_cards_a','red_card'=>'red_cards_a'];
        if($action==='player_event'){
            $kind=(string)($input['event_type']??'');$player=$input['player_id']??'';
            if(!isset($counters[$kind])||!is_scalar($player)||!ctype_digit((string)$player))throw new DomainException('Selecione um jogador e um evento valido.');
            if($kind!=='goal'&&!friendlyCardsEnabled($match))throw new DomainException('Cartoes estao desativados neste campeonato.');
            $q=$pdo->prepare("SELECT COALESCE(lineup_team,'team_1') FROM match_lineup WHERE match_id=? AND player_id=? AND status IN ('starter','reserve')");$q->execute([$id,(int)$player]);$team=$q->fetchColumn();
            if(!in_array($team,matchAgendaTraining($match)?['team_1','team_2']:['team_1'],true))throw new DomainException('Selecione um titular ou reserva da escalacao desta partida.');
            $column=$team==='team_2'?str_replace('_a','_b',$counters[$kind]):$counters[$kind];if((int)($match[$column]??0)>=999)throw new DomainException('Limite de registros atingido.');
            $pdo->prepare("INSERT INTO live_match_events(match_id,player_id,event_type,team_key,created_by_user_id) VALUES(?,?,?,?,?)")->execute([$id,(int)$player,$kind,$team,$actor]);$delta=1;
        }else{
            $event=$input['event_id']??'';if(!is_scalar($event)||!ctype_digit((string)$event))throw new DomainException('Evento invalido.');
            $side=matchAgendaTraining($match)?'':" AND team_key='team_1'";
            $q=$pdo->prepare("SELECT * FROM live_match_events WHERE id=? AND match_id=? {$side} FOR UPDATE");$q->execute([(int)$event,$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row||$row['revoked_at']!==null)throw new DomainException('Evento indisponivel ou ja desfeito.');
            if($match['status']==='live'){$latest=$pdo->prepare("SELECT MAX(id) FROM live_match_events WHERE match_id=? {$side} AND revoked_at IS NULL");$latest->execute([$id]);if((int)$latest->fetchColumn()!==(int)$event)throw new DomainException('Durante o jogo, desfaça somente o ultimo registro.');}
            $column=$counters[$row['event_type']]??null;if($column&&$row['team_key']==='team_2')$column=str_replace('_a','_b',$column);if(!$column||(int)($match[$column]??0)<1)throw new DomainException('Confira os totais da partida antes de desfazer este evento.');
            $pdo->prepare('UPDATE live_match_events SET revoked_at=NOW(),revoked_by_user_id=? WHERE id=?')->execute([$actor,(int)$event]);$delta=-1;
        }
        $pdo->prepare('UPDATE matches SET '.$column.'=COALESCE('.$column.',0)+?,live_revision=live_revision+1 WHERE id=?')->execute([$delta,$id]);
        $updated=matchAgendaGet($pdo,$id);$pdo->commit();return $updated;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
