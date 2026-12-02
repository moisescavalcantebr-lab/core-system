<?php
declare(strict_types=1);
/** All DATETIME values in this agenda represent Sao Paulo wall time. */
function matchAgendaNow(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')); }
function matchAgendaCutoff(): string { return matchAgendaNow()->modify('-24 hours')->format('Y-m-d H:i:s'); }
function matchAgendaLifecycleSchema(PDO $pdo): void {
    $columns=$pdo->query('SHOW COLUMNS FROM matches')->fetchAll(PDO::FETCH_COLUMN);
    foreach(['started_at'=>'DATETIME NULL','review_source'=>'VARCHAR(32) NULL','cancellation_reason'=>'TEXT NULL','canceled_at'=>'DATETIME NULL','canceled_by_user_id'=>'INT NULL'] as $column=>$type)
        if(!in_array($column,$columns,true)) $pdo->exec('ALTER TABLE matches ADD COLUMN '.$column.' '.$type);
    $pdo->exec("CREATE TABLE IF NOT EXISTS match_lifecycle_logs(id INT AUTO_INCREMENT PRIMARY KEY,match_id INT NOT NULL,action VARCHAR(32) NOT NULL,actor_user_id INT NULL,details TEXT NULL,created_at DATETIME NOT NULL,INDEX(match_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Old live games have no reliable actual start: grant a full 24-hour grace period.
    $pdo->prepare("UPDATE matches SET started_at=? WHERE status='live' AND started_at IS NULL")->execute([matchAgendaNow()->format('Y-m-d H:i:s')]);
}
function matchAgendaLog(PDO $pdo,int $id,string $action,?int $actor,array $details=[]): void {
    $pdo->prepare('INSERT INTO match_lifecycle_logs(match_id,action,actor_user_id,details,created_at) VALUES(?,?,?,?,?)')->execute([$id,$action,$actor,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),matchAgendaNow()->format('Y-m-d H:i:s')]);
}
/** Must run under the shared agenda mutex. Never confirms attendance or results. */
function matchAgendaExpireLocked(PDO $pdo,?DateTimeImmutable $now=null): int {
    $now=($now??matchAgendaNow())->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    $cutoff=$now->modify('-24 hours')->format('Y-m-d H:i:s');
    $q=$pdo->prepare("SELECT id,status,score_a,score_b FROM matches WHERE (status='scheduled' AND match_date<=?) OR (status='live' AND started_at<=?) FOR UPDATE");$q->execute([$cutoff,$cutoff]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as $row){
        $source=$row['status']==='live'?'timeout_live':'timeout_scheduled';
        $pdo->prepare("UPDATE matches SET status='review',preparation_state='none',review_source=?,closed_at=?,live_revision=live_revision+1 WHERE id=?")->execute([$source,$now->format('Y-m-d H:i:s'),$row['id']]);
        matchAgendaLog($pdo,(int)$row['id'],$source,null,['previous_status'=>$row['status'],'score_a'=>$row['score_a'],'score_b'=>$row['score_b'],'reason'=>'Prazo de 24 horas sem encerramento ou inicio']);
    }
    return count($rows);
}
function matchAgendaProcessTimeouts(PDO $pdo,?DateTimeImmutable $now=null): int {
    matchAgendaLock($pdo);
    try{$count=matchAgendaExpireLocked($pdo,$now);$pdo->commit();return $count;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function matchAgendaUpcoming(PDO $pdo,int $limit=4):array {
    $limit=max(1,min(4,$limit));$filter=matchAgendaFree()?" AND c.context='external' AND c.type='friendly'":'';
    $q=$pdo->prepare("SELECT m.*,c.name AS competition_name,c.context AS competition_context,c.type AS competition_type FROM matches m LEFT JOIN competitions c ON c.id=m.competition_id WHERE m.status='scheduled' AND (m.match_date IS NULL OR m.match_date>?) {$filter} ORDER BY m.match_date IS NULL,m.match_date,m.id LIMIT {$limit}");$q->execute([matchAgendaCutoff()]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function matchAgendaNext(PDO $pdo):?array{return matchAgendaUpcoming($pdo,1)[0]??null;}
function matchAgendaNextReady(PDO $pdo):?array {
    $filter=matchAgendaFree()?" AND c.context='external' AND c.type='friendly'":'';
    $q=$pdo->prepare("SELECT m.*,c.name AS competition_name,c.context AS competition_context,c.type AS competition_type FROM matches m LEFT JOIN competitions c ON c.id=m.competition_id WHERE m.status='scheduled' AND (m.match_date IS NULL OR m.match_date>?) AND (m.preparation_state='confirmed' OR NOT ((COALESCE(c.context,'')='external' AND COALESCE(c.type,'') IN ('friendly','championship')) OR (COALESCE(c.context,'')='internal' AND COALESCE(c.type,'')='training'))) {$filter} ORDER BY m.match_date IS NULL,m.match_date,m.id LIMIT 1");$q->execute([matchAgendaCutoff()]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function matchAgendaRequireNext(PDO $pdo,int $id): void {
    $next=matchAgendaNextReady($pdo);if(!$next||(int)$next['id']!==$id)throw new DomainException('Inicie a primeira partida pronta por ordem de data. Consulte Partidas.');
}
/** Serialize creation/edit with matchAgendaLock before calling this guard. */
function matchAgendaValidateSchedule(PDO $pdo,string $date,int $except=0): string {
    $date=str_replace('T',' ',trim($date));if(strlen($date)===16)$date.=':00';
    $parsed=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,new DateTimeZone('America/Sao_Paulo'));
    if(!$parsed||$parsed->format('Y-m-d H:i:s')!==$date)throw new DomainException('Informe uma data e hora validas.');
    $q=$pdo->prepare("SELECT m.id,m.participant_b,m.match_date,c.name AS competition_name FROM matches m LEFT JOIN competitions c ON c.id=m.competition_id WHERE m.id<>? AND m.status IN ('scheduled','live') AND m.match_date>? AND m.match_date<? ORDER BY m.match_date LIMIT 1");
    $q->execute([$except,$parsed->modify('-2 hours')->format('Y-m-d H:i:s'),$parsed->modify('+2 hours')->format('Y-m-d H:i:s')]);
    if($row=$q->fetch(PDO::FETCH_ASSOC))throw new DomainException('Mantenha pelo menos 2 horas entre os inicios. Conflito com '.($row['competition_name']??'Partida').' x '.($row['participant_b']??'adversario').' em '.date('d/m/Y H:i',strtotime($row['match_date'])).'.');
    return $date;
}

function matchAgendaScheduleLimit():int{return function_exists('projectPlanLimit')?max(0,projectPlanLimit('matches_scheduled_per_competition',0)):0;}
function matchAgendaAssertScheduleCapacity(PDO $pdo,int $competitionId,int $except=0):void{
    $limit=matchAgendaScheduleLimit();if(!$limit)return;
    $q=$pdo->prepare("SELECT COUNT(*) FROM matches WHERE competition_id=? AND status='scheduled' AND id<>?");$q->execute([$competitionId,$except]);
    if((int)$q->fetchColumn()>=$limit)throw new DomainException('Limite de '.$limit.' partidas agendadas nesta competicao.');
}
function matchAgendaHasAddon():bool{return defined('PROJECT_PATH')&&is_file(PROJECT_PATH.'/modules/agenda_futebol/module.json')&&is_file(PROJECT_PATH.'/web/admin/agenda/index.php');}
function matchAgendaManagementHome(int $competitionId=0):string{return matchAgendaHasAddon()?PROJECT_URL.'/admin/agenda/index.php'.($competitionId?'?competition_id='.$competitionId:''):PROJECT_URL.'/admin/competicoes/'.($competitionId?'view.php?id='.$competitionId:'index.php');}

/** Sporting state ends now; money is reviewed separately in Financeiro. */
function matchAgendaCancel(PDO $pdo,int $id,int $actor,string $reason,int $revision):void{
 $reason=trim($reason);if($actor<=0||mb_strlen($reason)<3||mb_strlen($reason)>2000)throw new DomainException('Informe a justificativa do cancelamento (3 a 2000 caracteres).');
 matchAgendaLock($pdo);
 try{
  if($pdo->query("SHOW TABLES LIKE 'finance_team_mutex'")->fetchColumn())$pdo->query('SELECT id FROM finance_team_mutex WHERE id=1 FOR UPDATE')->fetchColumn();
  $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role='ADMIN' AND status='active'");$q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Acesso negado.');
  $match=matchAgendaGet($pdo,$id,true);if(!$match)throw new DomainException('Partida não encontrada.');
  if($match['status']==='canceled'){$pdo->commit();return;}
  if(!in_array($match['status'],['scheduled','live','review'],true))throw new DomainException('Partida finalizada exige revisão do resultado antes de cancelar.');
  matchAgendaAssertPlan($match);
  if((int)$match['live_revision']!==$revision)throw new DomainException('A partida mudou. Reabra o cancelamento.');
  $pdo->prepare("UPDATE matches SET status='canceled',preparation_state='none',cancellation_reason=?,canceled_by_user_id=?,canceled_at=?,closed_at=?,live_revision=live_revision+1 WHERE id=?")->execute([$reason,$actor,matchAgendaNow()->format('Y-m-d H:i:s'),matchAgendaNow()->format('Y-m-d H:i:s'),$id]);
  matchAgendaLog($pdo,$id,'canceled',$actor,['reason'=>$reason,'previous_status'=>$match['status'],'financial_review'=>'separate']);
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
