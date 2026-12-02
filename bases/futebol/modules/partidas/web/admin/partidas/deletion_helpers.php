<?php
declare(strict_types=1);
function matchDeletionColumn(PDO $pdo,string $table,string $column):bool{
 $q=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$q->execute([$table,$column]);return (bool)$q->fetchColumn();
}
function matchDeletionFinance(PDO $pdo):bool{
 if(!matchDeletionColumn($pdo,'finance_team_activity_links','match_id'))return false;
 $file=__DIR__.'/../financeiro/time_helpers.php';if(!is_file($file))throw new DomainException('Sincronize o Financeiro do Time antes de excluir registros com vínculos financeiros.');require_once $file;return true;
}
function matchDeletionPrepare(PDO $pdo):void{
 if($pdo->inTransaction())throw new LogicException('Prepare as migrações antes da transação.');
 if(matchDeletionFinance($pdo))financeTeamEnsureSchema($pdo);
}
function matchDeletionLockFinance(PDO $pdo):void{
 if(matchDeletionColumn($pdo,'finance_team_mutex','id')){if(!$pdo->query('SELECT id FROM finance_team_mutex WHERE id=1 FOR UPDATE')->fetchColumn())throw new RuntimeException('Controle financeiro indisponível.');}
}
function matchDeletionTables():array{return ['match_attendance','match_lineup','match_confirmation_logs','live_match_events','match_lifecycle_logs','match_confirmations','match_availability_responses','match_availability_settings','statistic_records','lineup_sheets','scoreboards','result_sets','finance_team_match_contributions'];}
function matchDeletionHasHistory(PDO $pdo,array $match):bool{
 if(!empty($match['started_at']))return true;
 foreach(['match_confirmation_logs','match_attendance','match_availability_responses','live_match_events','statistic_records','result_sets']as$table)if(matchDeletionColumn($pdo,$table,'match_id')){$q=$pdo->prepare("SELECT 1 FROM `$table` WHERE match_id=? LIMIT 1");$q->execute([$match['id']]);if($q->fetchColumn())return true;}
 if(matchDeletionColumn($pdo,'finance_team_activity_links','match_id')){$q=$pdo->prepare('SELECT 1 FROM finance_team_activity_links WHERE match_id=? LIMIT 1');$q->execute([$match['id']]);if($q->fetchColumn())return true;}
 if(matchDeletionColumn($pdo,'match_confirmations','finance_entry_id')){$q=$pdo->prepare("SELECT 1 FROM match_confirmations WHERE match_id=? AND (finance_entry_id IS NOT NULL OR payment_status='paid') LIMIT 1");$q->execute([$match['id']]);if($q->fetchColumn())return true;}
 return false;
}
function matchDeletionBlockers(PDO $pdo,array $match):array{
 $id=(int)$match['id'];$issues=[];
 if(in_array($match['status'],['live','review'],true))$issues[]=['message'=>'Resolva o andamento ou a conferência da partida antes de excluir.','path'=>'/admin/partidas/cancel.php?id='.$id,'player_id'=>0];
 elseif($match['status']==='scheduled'&&matchDeletionHasHistory($pdo,$match))$issues[]=['message'=>'Cancele este agendamento antes de excluir seus registros.','path'=>'/admin/partidas/cancel.php?id='.$id,'player_id'=>0];
 try{
  if(matchDeletionFinance($pdo))$issues=array_merge($issues,financeTeamDeletionMatchBlockers($pdo,$match));
  elseif(matchDeletionColumn($pdo,'match_confirmations','finance_entry_id')){$q=$pdo->prepare('SELECT finance_entry_id FROM match_confirmations WHERE match_id=? AND finance_entry_id IS NOT NULL LIMIT 1');$q->execute([$id]);if($entry=$q->fetchColumn())$issues[]=['message'=>'Vínculo financeiro legado com lançamento #'.$entry.'. Sincronize o financeiro para conferir este registro.','path'=>'/admin/partidas/availability.php?id='.$id,'player_id'=>0];}
 }catch(DomainException $e){$issues[]=['message'=>$e->getMessage(),'path'=>'/admin/financeiro/index.php','player_id'=>0];}
 return $issues;
}
function matchDeletionDeleteLocked(PDO $pdo,array $match,int $actor):void{
 if(!$pdo->inTransaction())throw new LogicException('Exclusão exige transação.');
 $issues=matchDeletionBlockers($pdo,$match);if($issues)throw new DomainException('Exclusão bloqueada: '.$issues[0]['message']);
 if(matchDeletionFinance($pdo))financeTeamArchiveMatchOrigin($pdo,$match,$actor);
 foreach(matchDeletionTables()as$table)if(matchDeletionColumn($pdo,$table,'match_id'))$pdo->prepare("DELETE FROM `$table` WHERE match_id=?")->execute([$match['id']]);
 $pdo->prepare('DELETE FROM matches WHERE id=?')->execute([$match['id']]);
}
function matchDeletionRefreshCompetition(PDO $pdo,int $competitionId):void{
 if(!$competitionId||!is_file(__DIR__.'/../competicoes/archive_helpers.php'))return;
 require_once __DIR__.'/../competicoes/competition_helpers.php';
 require_once __DIR__.'/../competicoes/archive_helpers.php';
 $q=$pdo->prepare('SELECT * FROM competitions WHERE id=? FOR UPDATE');$q->execute([$competitionId]);$competition=$q->fetch(PDO::FETCH_ASSOC);if(!$competition)return;
 if($competition['status']==='finished'){
  $old=json_decode($competition['closed_snapshot']??'null',true)?:[];
  $refresh=$competition;$refresh['closed_snapshot']=null;$refresh['status']='active';
  if($competition['context']==='internal'&&is_file(__DIR__.'/../classificacao/fields.php')){require_once __DIR__.'/../classificacao/fields.php';classificationRebuildInternalCompetition($pdo,$competitionId,true);}
  $snapshot=competitionArchiveSnapshot($pdo,$refresh);$snapshot['closed_at']=$old['closed_at']??$competition['finished_at']??$snapshot['closed_at'];
  $pdo->prepare('UPDATE competitions SET closed_snapshot=? WHERE id=?')->execute([json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$competitionId]);
 }elseif($competition['context']==='internal'&&is_file(__DIR__.'/../classificacao/fields.php')){require_once __DIR__.'/../classificacao/fields.php';classificationRebuildInternalCompetition($pdo,$competitionId);}
}
