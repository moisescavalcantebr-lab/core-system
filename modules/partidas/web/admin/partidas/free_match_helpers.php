<?php
declare(strict_types=1);
function freeMatchScore(mixed $value):int{if(!is_scalar($value)||!preg_match('/^\d{1,3}$/D',(string)$value))throw new DomainException('Informe um placar inteiro entre 0 e 999.');return (int)$value;}
function freeMatchReviewPlayers(PDO $pdo,int $id):array{$q=$pdo->prepare("SELECT p.id,p.name,p.status,l.status AS lineup_status,a.status AS attendance_status FROM players p LEFT JOIN match_lineup l ON l.match_id=? AND l.player_id=p.id LEFT JOIN match_attendance a ON a.match_id=? AND a.player_id=p.id WHERE p.status='active' OR l.id IS NOT NULL ORDER BY l.id IS NULL,l.status,p.name");$q->execute([$id,$id]);return $q->fetchAll(PDO::FETCH_ASSOC);}
/** One lock serializes saving, closure, final review and preparation. */
function freeMatchAction(PDO $pdo,int $id,array $input,int $actor):array{
 if($actor<=0)throw new DomainException('Responsavel invalido.');$action=(string)($input['action']??'');if(!in_array($action,['save','close','finalize_review'],true))throw new DomainException('Acao invalida.');
 matchAgendaLock($pdo);
 try{
  $match=matchAgendaGet($pdo,$id,true);if(!$match||!matchAgendaApplies($match))throw new DomainException('Partida indisponivel.');
  if(($action==='close'&&$match['status']==='review')||($action==='finalize_review'&&$match['status']==='finished')){$pdo->commit();return $match;}
  if($action==='finalize_review'){
   if($match['status']!=='review'&&!matchAgendaReview($match))throw new DomainException('Encerre o jogo antes da conferencia.');
   if(($input['attendance_reviewed']??'')!=='1')throw new DomainException('Confira o placar e quem realmente participou.');
   $a=freeMatchScore($input['score_a']??'');$b=freeMatchScore($input['score_b']??'');friendlyEventValidateScore($pdo,$match,$a);
   if(!isset($input['revision'])||!ctype_digit((string)$input['revision'])||(int)$input['revision']!==(int)$match['live_revision'])throw new DomainException('A partida mudou. Reabra a conferencia antes de salvar.');
   $players=freeMatchReviewPlayers($pdo,$id);$allowed=array_fill_keys(array_column($players,'id'),true);$selected=$input['player_ids']??[];
   if(!is_array($selected)||count($selected)>30)throw new DomainException('Selecione ate 30 participantes.');$ids=[];
   foreach($selected as $player){if(!is_scalar($player)||!ctype_digit((string)$player)||!isset($allowed[(int)$player])||isset($ids[(int)$player]))throw new DomainException('Participante invalido.');$ids[(int)$player]=true;}
   friendlyEventValidatePlayers($pdo,$match,$ids);
   $q=$pdo->prepare("INSERT INTO match_attendance(match_id,player_id,status,points,notes) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),points=VALUES(points),notes=VALUES(notes)");
   foreach($players as $player){$present=isset($ids[(int)$player['id']]);$q->execute([$id,$player['id'],$present?'present':'no_response',$present?'1.0':'0.0','Conferencia final da partida']);}
   $pdo->prepare("UPDATE matches SET score_a=?,score_b=?,status='finished',preparation_state='none',reviewed_at=NOW(),reviewed_by_user_id=?,live_revision=live_revision+1 WHERE id=?")->execute([$a,$b,$actor,$id]);
  }else{
   if($match['status']!=='live')throw new DomainException('O jogo nao esta em andamento. Atualizacoes tardias nao alteram o resultado.');
   if(!isset($input['revision'])||!ctype_digit((string)$input['revision'])||(int)$input['revision']!==(int)$match['live_revision'])throw new DomainException('Placar alterado em outra aba. Reabra a partida para conferir.');
   $a=freeMatchScore($input['score_a']??'');$b=freeMatchScore($input['score_b']??'');friendlyEventValidateScore($pdo,$match,$a);
   if($action==='close')$pdo->prepare("UPDATE matches SET score_a=?,score_b=?,status='review',preparation_state='none',closed_at=NOW(),live_revision=live_revision+1 WHERE id=?")->execute([$a,$b,$id]);
   else $pdo->prepare('UPDATE matches SET score_a=?,score_b=?,live_revision=live_revision+1 WHERE id=?')->execute([$a,$b,$id]);
  }
  $match=matchAgendaGet($pdo,$id);$pdo->commit();return $match;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
