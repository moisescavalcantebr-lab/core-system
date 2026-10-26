<?php
declare(strict_types=1);
require_once __DIR__.'/agenda_lifecycle.php';
function matchAgendaFree():bool{return function_exists('footballPlanIsFree')&&footballPlanIsFree();}
function matchAgendaFriendly(array $match):bool{return ($match['competition_context']??$match['context']??'')==='external'&&($match['competition_type']??$match['type']??'')==='friendly';}
function matchAgendaChampionship(array $match):bool{return ($match['competition_context']??$match['context']??'')==='external'&&($match['competition_type']??$match['type']??'')==='championship';}
function matchAgendaApplies(array $match):bool{return matchAgendaFriendly($match)||matchAgendaChampionship($match);}
function matchAgendaAssertPlan(array $match):void{if(matchAgendaFree()&&!matchAgendaFriendly($match))throw new DomainException('Campeonato fica disponivel a partir do Start.');}
function matchAgendaToday():string{return (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');}
function matchAgendaReview(array $match):bool{return ($match['status']??'')==='scheduled'&&!empty($match['match_date'])&&$match['match_date']<=matchAgendaCutoff();}
function matchAgendaGet(PDO $pdo,int $id,bool $lock=false):array{$q=$pdo->prepare('SELECT m.*,c.context AS competition_context,c.type AS competition_type,c.cards_enabled AS competition_cards_enabled,c.name AS competition_name FROM matches m LEFT JOIN competitions c ON c.id=m.competition_id WHERE m.id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:[];}
function matchAgendaBusy(PDO $pdo,int $except=0):bool{$q=$pdo->prepare("SELECT id FROM matches WHERE id<>? AND status='live' LIMIT 1");$q->execute([$except]);return (bool)$q->fetchColumn();}
function matchAgendaPreparationCount(PDO $pdo):int{$q=$pdo->prepare("SELECT COUNT(*) FROM matches WHERE status='scheduled' AND preparation_state IN ('draft','confirmed') AND (match_date IS NULL OR match_date>?)");$q->execute([matchAgendaCutoff()]);return (int)$q->fetchColumn();}

function matchAgendaLabel(array $match):string{if(matchAgendaReview($match))return 'Revisao pendente';return ['review'=>'Aguardando conferencia','live'=>'Em andamento','finished'=>'Finalizada','canceled'=>'Cancelada'][$match['status']]??(['draft'=>'Em preparacao','confirmed'=>'Escalacao confirmada'][$match['preparation_state']??'none']??'Agendada · aguardando escalacao');}
function matchAgendaLock(PDO $pdo):void{if($pdo->inTransaction())throw new LogicException('Transacao de agenda ja aberta.');$pdo->beginTransaction();$pdo->query('SELECT id FROM match_agenda_mutex WHERE id=1 FOR UPDATE')->fetchColumn();}
function matchAgendaReady(PDO $pdo,array $match):void{
 $q=$pdo->prepare("SELECT COUNT(*) FROM match_lineup WHERE match_id=? AND status='starter'");$q->execute([$match['id']]);if(!(int)$q->fetchColumn()||empty($match['lineup_snapshot_at']))throw new DomainException('Escale pelo menos um titular antes de confirmar.');
 $q=$pdo->prepare("SELECT COUNT(*) FROM match_lineup l LEFT JOIN players p ON p.id=l.player_id WHERE l.match_id=? AND (p.id IS NULL OR p.status<>'active')");$q->execute([$match['id']]);if((int)$q->fetchColumn())throw new DomainException('Revise os jogadores inativos antes de confirmar ou iniciar.');
}
function matchAgendaAction(PDO $pdo,int $id,string $action):void{
 if(!in_array($action,['prepare','refresh','confirm','release','start'],true))throw new DomainException('Acao invalida.');
 // Formation migrations must finish before opening the atomic agenda transaction.
 matchLineupOwnTeam($pdo);matchAgendaLock($pdo);
 try{
  $match=matchAgendaGet($pdo,$id,true);if(!$match||!matchAgendaApplies($match))throw new DomainException('Partida indisponivel neste fluxo.');
  matchAgendaAssertPlan($match);
  if($action==='start'&&$match['status']==='live'){$pdo->commit();return;}
  if($match['status']==='review')throw new DomainException('Partida em revisao. Confira, reagende ou cancele.');
  if($match['status']!=='scheduled')throw new DomainException('Esta partida nao permite preparar a escalacao.');
  if($action!=='release'&&matchAgendaReview($match))throw new DomainException('Partida em revisao. Reagende ou registre o resultado e finalize.');
  if($action==='start'){if(matchAgendaBusy($pdo,$id))throw new DomainException('Encerre a partida em andamento antes de iniciar outra.');if($match['preparation_state']!=='confirmed')throw new DomainException('Confirme a escalacao antes de iniciar.');matchAgendaRequireNext($pdo,$id);}
  if(in_array($action,['prepare','refresh'],true)&&$match['preparation_state']==='none'&&matchAgendaPreparationCount($pdo)>=4)throw new DomainException('Limite de 4 partidas em preparacao. Desfaça uma preparacao ou encerre um jogo para liberar outra.');
  if($action==='release'){$pdo->prepare("UPDATE matches SET preparation_state='none' WHERE id=?")->execute([$id]);}
  elseif($action==='prepare'||$action==='refresh'){
   $pdo->prepare("UPDATE matches SET lineup_mode='team_roster' WHERE id=?")->execute([$id]);
   if($action==='refresh'){
    $q=$pdo->prepare("SELECT COUNT(*) FROM match_confirmations WHERE match_id=? AND (finance_entry_id IS NOT NULL OR payment_status='paid')");$q->execute([$id]);if((int)$q->fetchColumn())throw new DomainException('Existem pagamentos vinculados. Revise individualmente sem substituir a escalacao.');
    $pdo->prepare('DELETE FROM match_lineup WHERE match_id=?')->execute([$id]);$pdo->prepare('DELETE FROM match_confirmations WHERE match_id=?')->execute([$id]);
    $pdo->prepare("UPDATE matches SET lineup_snapshot_at=NULL,field_type_snapshot=NULL,field_slots_snapshot_json=NULL WHERE id=?")->execute([$id]);
   }
   $pdo->prepare("UPDATE matches SET preparation_state=IF(preparation_state='none' OR ?='refresh','draft',preparation_state) WHERE id=?")->execute([$action,$id]);
   matchLineupSyncTeamRosterSnapshot($pdo,$id,true);
  }elseif($action==='confirm'){
   if(!in_array($match['preparation_state'],['draft','confirmed'],true))throw new DomainException('Prepare a escalacao primeiro.');matchAgendaReady($pdo,$match);
   $pdo->prepare("UPDATE matches SET preparation_state='confirmed' WHERE id=?")->execute([$id]);
  }else{
   if($match['preparation_state']!=='confirmed')throw new DomainException('Confirme a escalacao antes de iniciar.');matchAgendaReady($pdo,$match);
   $pdo->prepare("UPDATE matches SET status='live',started_at=? WHERE id=?")->execute([matchAgendaNow()->format('Y-m-d H:i:s'),$id]);
  }
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
/** Editing a prepared lineup is serialized with confirmation/start and invalidates confirmation. */
function matchAgendaEditBegin(PDO $pdo,int $id):bool{
 $match=matchAgendaGet($pdo,$id);if(!matchAgendaApplies($match))return false;matchAgendaAssertPlan($match);
 matchAgendaLock($pdo);try{$match=matchAgendaGet($pdo,$id,true);if($match['status']!=='scheduled'||matchAgendaReview($match)||!in_array($match['preparation_state'],['draft','confirmed'],true))throw new DomainException('Prepare esta partida na agenda antes de ajustar os jogadores. Partidas iniciadas ficam preservadas.');$pdo->prepare("UPDATE matches SET preparation_state='draft' WHERE id=?")->execute([$id]);return true;}catch(Throwable $e){$pdo->rollBack();throw $e;}
}
function matchAgendaEditGuard(PDO $pdo,int $id):bool{try{return matchAgendaEditBegin($pdo,$id);}catch(DomainException $e){flash('error',$e->getMessage());redirect(matchAgendaHome($pdo,$id));return false;}}

function matchAgendaHome(PDO $pdo,int $id):string{$match=matchAgendaGet($pdo,$id);return matchAgendaManagementHome((int)($match['competition_id']??0));}
