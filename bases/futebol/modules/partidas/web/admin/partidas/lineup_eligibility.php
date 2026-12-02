<?php
declare(strict_types=1);
require_once __DIR__.'/availability_helpers.php';
function matchLineupAvailabilityResponses(PDO $pdo,int $id):array{
 if(!matchAvailabilityInstalled($pdo))return [];$q=$pdo->prepare('SELECT player_id,status FROM match_availability_responses WHERE match_id=?');$q->execute([$id]);return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}
function matchLineupConfirmedOnly(PDO $pdo,int $id):bool{
 $q=$pdo->prepare('SELECT lineup_confirmed_only FROM matches WHERE id=?');$q->execute([$id]);$choice=$q->fetchColumn();if($choice!==null&&$choice!==false)return (bool)$choice;
 if(!matchAvailabilityInstalled($pdo))return false;$settings=matchAvailabilitySettings($pdo,$id);return isset($settings['match_id'])||count(matchLineupAvailabilityResponses($pdo,$id))>0;
}
function matchLineupAssertEligibleAddition(PDO $pdo,int $matchId,int $playerId):void{
 if(!matchLineupConfirmedOnly($pdo,$matchId))return;
 $q=$pdo->prepare("SELECT COUNT(*) FROM match_lineup WHERE match_id=? AND player_id=? AND status IN ('starter','reserve')");$q->execute([$matchId,$playerId]);if((int)$q->fetchColumn())return;
 if((matchLineupAvailabilityResponses($pdo,$matchId)[$playerId]??'')!=='confirmed')throw new DomainException('Registre Vai em Confirmação para o jogo ou desative o filtro Somente confirmados antes de escalar este jogador.');
}
function matchLineupPresenceGroups(array $players,array $responses,bool $only):array{
 $groups=['starter'=>['title'=>'Titulares','players'=>[]],'reserve'=>['title'=>'Banco','players'=>[]],'available'=>['title'=>'Disponíveis para a partida','players'=>[]],'pending'=>['title'=>'Sem resposta','players'=>[]],'declined'=>['title'=>'Não vai','players'=>[]]];
 foreach($players as$player){$player['availability_status']=$responses[$player['id']]??'pending';$presence=$responses[$player['id']]??($only?'pending':$player['presence_status']);$player['presence_status']=$presence;
  $group=in_array($player['lineup_status']??'',['starter','reserve'],true)?$player['lineup_status']:($presence==='declined'?'declined':($only&&$player['availability_status']!=='confirmed'?'pending':'available'));
  $groups[$group]['players'][]=$player;
 }
 return $groups;
}
