<?php
declare(strict_types=1);

function matchAvailabilityInstalled(PDO $pdo): bool
{
    return (bool)$pdo->query("SHOW TABLES LIKE 'match_availability_settings'")->fetchColumn();
}
function matchAvailabilityEnsureSchema(PDO $pdo): void
{
    if(matchAvailabilityInstalled($pdo)&&$pdo->query("SHOW TABLES LIKE 'match_availability_responses'")->fetchColumn())return;
    $pdo->exec(file_get_contents(PROJECT_PATH.'/modules/partidas/database/availability.sql'));
}
function matchAvailabilityMatch(PDO $pdo,int $id,bool $lock=false): array
{
    $q=$pdo->prepare("SELECT m.*,c.status competition_status,NOW() server_now FROM matches m JOIN competitions c ON c.id=m.competition_id WHERE m.id=?".($lock?' FOR UPDATE':''));
    $q->execute([$id]);$match=$q->fetch(PDO::FETCH_ASSOC);
    if(!$match)throw new DomainException('Partida não encontrada.');
    return $match;
}
function matchAvailabilitySettings(PDO $pdo,int $id): array
{
    if(!matchAvailabilityInstalled($pdo))return ['is_open'=>0,'deadline'=>null];
    $q=$pdo->prepare('SELECT * FROM match_availability_settings WHERE match_id=?');$q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC)?:['is_open'=>0,'deadline'=>null];
}
function matchAvailabilityOpen(array $match,array $settings): bool
{
    $now=$match['server_now'];
    return $match['status']==='scheduled'&&$match['competition_status']==='active'&&!empty($settings['is_open'])
        &&(empty($settings['deadline'])||$settings['deadline']>$now)
        &&(empty($match['match_date'])||$match['match_date']>$now);
}
function matchAvailabilityResponse(PDO $pdo,int $id,int $playerId): array
{
    if(!matchAvailabilityInstalled($pdo))return [];
    $q=$pdo->prepare('SELECT * FROM match_availability_responses WHERE match_id=? AND player_id=?');$q->execute([$id,$playerId]);return $q->fetch(PDO::FETCH_ASSOC)?:[];
}
function matchAvailabilityLabel(?string $status): string
{
    return ['confirmed'=>'Vai','declined'=>'Não vai'][$status??'']??'Pendente';
}
/** Availability preserves lineup/attendance; a configured fee creates only a receivable. */
function matchAvailabilityFinancialLinked(PDO $pdo,int $matchId,int $playerId):bool{
 if(!$pdo->query("SHOW TABLES LIKE 'finance_team_activity_links'")->fetchColumn())return false;
 $q=$pdo->prepare("SELECT 1 FROM finance_team_activity_links l LEFT JOIN finance_team_charges c ON l.target_kind='charge' AND c.id=l.target_id LEFT JOIN finance_entries e ON l.target_kind='entry' AND e.id=l.target_id WHERE l.match_id=? AND (c.beneficiary_player_id=? OR (e.party_module='jogadores' AND e.party_id=?)) LIMIT 1");$q->execute([$matchId,$playerId,$playerId]);return (bool)$q->fetchColumn();
}
function matchAvailabilityWrite(PDO $pdo,int $id,int $playerId,string $status,int $actor,string $source): void
{
    if(!in_array($status,['confirmed','declined'],true)||!in_array($source,['player','admin'],true))throw new DomainException('Resposta inválida.');
    if($source==='admin')matchAvailabilityEnsureSchema($pdo);
    elseif(!matchAvailabilityInstalled($pdo))throw new DomainException('As confirmações ainda não foram abertas pelo admin.');
    require_once __DIR__.'/contribution_helpers.php';$financial=matchContributionRuntime($pdo);
    if($financial)financeTeamTransaction($pdo);else $pdo->beginTransaction();
    try{
        $match=matchAvailabilityMatch($pdo,$id,true);
        $q=$pdo->prepare('SELECT id,role,status FROM project_users WHERE id=? FOR UPDATE');$q->execute([$actor]);$user=$q->fetch(PDO::FETCH_ASSOC);
        if(!$user||$user['status']!=='active')throw new DomainException('Acesso indisponível.');
        $q=$pdo->prepare('SELECT id,user_id,status FROM players WHERE id=? FOR UPDATE');$q->execute([$playerId]);$player=$q->fetch(PDO::FETCH_ASSOC);
        if(!$player||$player['status']!=='active')throw new DomainException('Jogador indisponível.');
        if($match['status']!=='scheduled'||$match['competition_status']!=='active')throw new DomainException('Esta partida não aceita novas respostas.');
        if($source==='admin'){
            if($user['role']!=='ADMIN')throw new DomainException('Acesso negado.');
        }else{
            if(!in_array($user['role'],['PLAYER','FINANCE'],true)||(int)$player['user_id']!==$actor)throw new DomainException('Acesso negado.');
            $q=$pdo->prepare("SELECT COUNT(*) FROM players WHERE user_id=?");$q->execute([$actor]);
            $singlePlayer=(int)$q->fetchColumn()===1;if(!$singlePlayer)throw new DomainException('Acesso negado.');
            if($financial&&matchAvailabilityFinancialLinked($pdo,$id,$playerId))throw new DomainException('Esta participação já possui vínculo financeiro. Solicite ao admin qualquer alteração.');
            if(!matchAvailabilityOpen($match,matchAvailabilitySettings($pdo,$id)))throw new DomainException('As confirmações estão encerradas ou ainda não foram abertas.');
        }
        $q=$pdo->prepare('INSERT INTO match_availability_responses(match_id,player_id,status,source,actor_user_id) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),source=VALUES(source),actor_user_id=VALUES(actor_user_id),updated_at=CURRENT_TIMESTAMP');
        $q->execute([$id,$playerId,$status,$source,$actor]);if($financial&&$status==='confirmed')financeTeamMatchEnsureCharge($pdo,$match,$playerId,$actor);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function matchAvailabilityConfigure(PDO $pdo,int $id,bool $open,string $deadline,int $actor): void
{
    $date=null;
    if($deadline!==''){
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$deadline);
        if(!$parsed||$parsed->format('Y-m-d\TH:i')!==$deadline)throw new DomainException('Prazo inválido.');
        $date=$parsed->format('Y-m-d H:i:s');
    }
    matchAvailabilityEnsureSchema($pdo);$pdo->beginTransaction();
    try{
        $match=matchAvailabilityMatch($pdo,$id,true);
        $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role='ADMIN' AND status='active' FOR UPDATE");$q->execute([$actor]);
        if(!$q->fetchColumn())throw new DomainException('Acesso negado.');
        if($match['status']!=='scheduled'||$match['competition_status']!=='active')throw new DomainException('Altere confirmações somente em partidas agendadas de competições abertas.');
        if($open&&($date!==null&&$date<=$match['server_now']))throw new DomainException('Informe um prazo futuro para abrir as confirmações.');
        if($date!==null&&!empty($match['match_date'])&&$date>$match['match_date'])throw new DomainException('O prazo deve ser anterior ou igual ao horário da partida.');
        $q=$pdo->prepare('INSERT INTO match_availability_settings(match_id,is_open,deadline,updated_by_user_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE is_open=VALUES(is_open),deadline=VALUES(deadline),updated_by_user_id=VALUES(updated_by_user_id)');
        $q->execute([$id,(int)$open,$date,$actor]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
