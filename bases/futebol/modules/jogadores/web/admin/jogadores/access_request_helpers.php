<?php
declare(strict_types=1);
if(!defined('PROJECT_PATH')){http_response_code(404);exit;}
require_once __DIR__.'/registration_helpers.php';require_once __DIR__.'/../partidas/presence_links.php';
function playerAccessRequestInstalled(PDO $pdo):bool{return (bool)$pdo->query("SHOW TABLES LIKE 'player_registration_requests'")->fetchColumn();}
function playerAccessRequestPlayer(PDO $pdo,array $target,bool $lock=false):?array{
 $q=$pdo->prepare('SELECT * FROM players WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$target['id']]);$player=$q->fetch(PDO::FETCH_ASSOC);return $player&&$player['status']==='active'&&(string)$player['created_at']===(string)$target['created_at']?$player:null;
}
function playerAccessRequestAccount(PDO $pdo,array $player,bool $lock=false):?array{
 $uid=$player['user_id'];if(!$uid&&!empty($player['participant_id'])&&playerParticipantsAvailable($pdo)){$q=$pdo->prepare('SELECT user_id FROM participants WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$player['participant_id']]);$uid=$q->fetchColumn();}
 if(!$uid)return null;$q=$pdo->prepare('SELECT id,status,role FROM project_users WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$uid]);return $q->fetch(PDO::FETCH_ASSOC)?:['id'=>$uid,'status'=>'inactive','role'=>''];
}
function playerAccessRequestPending(PDO $pdo,int $playerId,bool $lock=false):?array{
 $q=$pdo->prepare("SELECT id FROM player_registration_requests WHERE invited_player_id=? AND status='pending' ORDER BY id LIMIT 1".($lock?' FOR UPDATE':''));$q->execute([$playerId]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function playerAccessRequestSubmit(PDO $pdo,array $input,string $key,string $token):int{
 if(!playerAccessFeatureEnabled())throw new DomainException('O acesso do jogador não está liberado. Fale com o administrador.');
 if(!preg_match('/^[a-f0-9]{64}$/D',$key)||!playerAccessRequestInstalled($pdo))throw new DomainException('Reabra o formulário ou peça ao administrador para conferir as solicitações.');
 $name=playerRegistrationText($input,'name');$username=strtolower(playerRegistrationText($input,'username'));$password=$input['password']??'';
 if($name===''||mb_strlen($name)>100)throw new DomainException('Informe seu nome, com até 100 caracteres.');
 if(!preg_match('/^[a-z0-9._-]{3,30}$/D',$username))throw new DomainException('Use um usuário com 3 a 30 letras minúsculas, números, ponto, hífen ou underline.');
 if(!is_string($password)||mb_strlen($password)<6||strlen($password)>72||trim($password)==='')throw new DomainException('Informe uma senha com 6 a 72 caracteres.');
 $hash=password_hash($password,PASSWORD_DEFAULT);$lock=playerRegistrationLock($pdo);
 try{
  $pdo->beginTransaction();$target=matchPresenceTarget($pdo,$token);$player=$target?playerAccessRequestPlayer($pdo,$target,true):null;
  if(!$player)throw new DomainException('Este link não está disponível. Peça uma lista atualizada ao administrador.');
  if(playerAccessRequestAccount($pdo,$player,true))throw new DomainException('Este jogador já possui uma conta. Fale diretamente com o administrador para tratar esse acesso.');
  $q=$pdo->prepare('SELECT id,invited_player_id FROM player_registration_requests WHERE submission_key=? FOR UPDATE');$q->execute([$key]);$existing=$q->fetch(PDO::FETCH_ASSOC);
  if($existing){if((int)$existing['invited_player_id']!==(int)$player['id'])throw new DomainException('Reabra o formulário do seu nome.');$pdo->commit();return (int)$existing['id'];}
  if(playerAccessRequestPending($pdo,(int)$player['id'],true))throw new DomainException('Já existe uma solicitação para este cadastro. Aguarde a conferência do administrador.');
  $q=$pdo->prepare('SELECT id FROM project_users WHERE username=? OR email=? LIMIT 1');$q->execute([$username,$username.'@local.player']);if($q->fetchColumn())throw new DomainException('Este usuário já está em uso. Escolha outro ou entre com sua conta.');
  $q=$pdo->prepare('INSERT INTO player_registration_requests(name,whatsapp,username,password_hash,pending_username,submission_key,invited_player_id,created_at) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$name,(string)($player['whatsapp']??''),$username,$hash,$username,$key,(int)$player['id'],playerRegistrationNow()]);$id=(int)$pdo->lastInsertId();$pdo->commit();return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('Já existe uma solicitação para este usuário. Aguarde a conferência ou escolha outro usuário.');throw $e;}
 finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
