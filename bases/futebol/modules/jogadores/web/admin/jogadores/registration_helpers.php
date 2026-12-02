<?php
declare(strict_types=1);
require_once __DIR__.'/positions_helper.php';

function playerRegistrationEnsureSchema(PDO $pdo): void
{
    $file=PROJECT_PATH.'/modules/jogadores/database/registration.sql';
    $sql=is_file($file)?file_get_contents($file):false;
    if(!is_string($sql)||trim($sql)==='')throw new RuntimeException('Sincronize o módulo Jogadores para preparar as solicitações.');
    $pdo->exec($sql);
}
function playerRegistrationNow(): string{return (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');}
function playerRegistrationPositions(): array{return ['GO'=>'Goleiro','ZC'=>'Zagueiro','LE'=>'Lateral esquerdo','LD'=>'Lateral direito','VOL'=>'Volante','MAT'=>'Meia','PTE'=>'Ponta esquerda','PTD'=>'Ponta direita','CA'=>'Atacante'];}
function playerRegistrationText(array $input,string $key): string
{
    if(isset($input[$key])&&!is_string($input[$key]))throw new DomainException('Confira os campos do formulário.');
    return trim($input[$key]??'');
}
function playerRegistrationValidate(array $input): array
{
    $data=[];foreach(['name','nickname','whatsapp','username','birth_date','preferred_position','dominant_foot']as$key)$data[$key]=playerRegistrationText($input,$key);
    if($data['name']===''||mb_strlen($data['name'])>100)throw new DomainException('Informe seu nome completo, com até 100 caracteres.');
    if(($error=playerValidateNickname($data['nickname']))!==null)throw new DomainException($error);
    if(!preg_match('/^[+0-9\s().-]+$/D',$data['whatsapp']))throw new DomainException('Informe um WhatsApp válido, com DDD.');
    $data['whatsapp']=preg_replace('/\D/','',$data['whatsapp']);
    if(strlen($data['whatsapp'])<10||strlen($data['whatsapp'])>15)throw new DomainException('Informe um WhatsApp válido, com DDD.');
    $data['username']=strtolower($data['username']);
    if(!preg_match('/^[a-z0-9._-]{3,30}$/D',$data['username']))throw new DomainException('Use um usuário com 3 a 30 letras minúsculas, números, ponto, hífen ou underline.');
    $password=$input['password']??'';$confirm=$input['confirm_password']??$password;
    if(!is_string($password)||!is_string($confirm)||mb_strlen($password)<6||strlen($password)>72||trim($password)===''||$password!==$confirm)throw new DomainException('Informe uma senha com 6 a 72 caracteres.');
    if($data['birth_date']!==''){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$data['birth_date']);if(!$date||$date->format('Y-m-d')!==$data['birth_date']||$data['birth_date']>substr(playerRegistrationNow(),0,10))throw new DomainException('Informe uma data de nascimento válida.');}
    if($data['preferred_position']!==''&&!isset(playerRegistrationPositions()[$data['preferred_position']]))throw new DomainException('Selecione uma posição preferencial válida.');
    if(!in_array($data['dominant_foot'],['','right','left','both'],true))throw new DomainException('Selecione um pé dominante válido.');
    $data['password_hash']=password_hash($password,PASSWORD_DEFAULT);
    return $data;
}
function playerRegistrationInvite(PDO $pdo,string $token,bool $lock=false): ?array
{
    if(!preg_match('/^[a-f0-9]{64}$/D',$token))return null;
    $q=$pdo->prepare('SELECT * FROM player_registration_invitations WHERE token_hash=?'.($lock?' FOR UPDATE':''));$q->execute([hash('sha256',$token)]);$invite=$q->fetch(PDO::FETCH_ASSOC);
    return $invite&&$invite['used_at']===null&&$invite['revoked_at']===null&&$invite['expires_at']>playerRegistrationNow()?$invite:null;
}
function playerRegistrationSubmit(PDO $pdo,array $input,string $key,string $token=''): int
{
    if(!playerAccessFeatureEnabled())throw new DomainException('Cadastro de jogador disponível a partir do Plano Start.');
    if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Reabra o formulário antes de enviar.');
    $data=playerRegistrationValidate($input);
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT id FROM player_registration_requests WHERE submission_key=? FOR UPDATE');$q->execute([$key]);$existing=$q->fetchColumn();if($existing){$pdo->commit();return (int)$existing;}
        $invite=$token!==''?playerRegistrationInvite($pdo,$token,true):null;
        if($token!==''&&!$invite)throw new DomainException('Este convite expirou ou já foi utilizado. Peça um novo ao administrador.');
        if(!$invite&&getSetting('player_public_registration_enabled','0')!=='1')throw new DomainException('Cadastro não liberado no momento.');
        $q=$pdo->prepare('SELECT id FROM project_users WHERE username=? OR email=? LIMIT 1');$q->execute([$data['username'],$data['username'].'@local.player']);if($q->fetchColumn())throw new DomainException('Este usuário já está em uso. Se já tem acesso, entre pelo login.');
        $q=$pdo->prepare('INSERT INTO player_registration_requests(name,nickname,whatsapp,username,password_hash,birth_date,preferred_position,dominant_foot,pending_username,submission_key,invited_player_id,invitation_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$data['name'],$data['nickname']?:null,$data['whatsapp'],$data['username'],$data['password_hash'],$data['birth_date']?:null,$data['preferred_position']?:null,$data['dominant_foot']?:null,$data['username'],$key,$invite['player_id']??null,$invite['id']??null,playerRegistrationNow()]);$id=(int)$pdo->lastInsertId();
        if($invite)$pdo->prepare('UPDATE player_registration_invitations SET used_at=?,request_id=? WHERE id=?')->execute([playerRegistrationNow(),$id,$invite['id']]);
        $pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('Já existe uma solicitação para este usuário. Aguarde a conferência ou escolha outro usuário.');throw $e;}
}
function playerRegistrationAdmin(PDO $pdo,int $actor): void
{
    $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role='ADMIN' AND status='active'");$q->execute([$actor]);
    if(!$q->fetchColumn()||!playerAccessFeatureEnabled())throw new DomainException('Acesso administrativo indisponível para esta operação.');
}
function playerRegistrationLock(PDO $pdo): string
{
    if($pdo->inTransaction())throw new LogicException('A conferência precisa iniciar sua própria transação.');
    $key='player_profile_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $q=$pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$key]);if((int)$q->fetchColumn()!==1)throw new DomainException('Outro cadastro está sendo conferido. Tente novamente.');return $key;
}
function playerRegistrationReview(PDO $pdo,int $id,array $input,int $actor): ?int
{
    playerRegistrationAdmin($pdo,$actor);$lock=playerRegistrationLock($pdo);
    try{
        $pdo->beginTransaction();$q=$pdo->prepare('SELECT * FROM player_registration_requests WHERE id=? FOR UPDATE');$q->execute([$id]);$request=$q->fetch(PDO::FETCH_ASSOC);
        if(!$request)throw new DomainException('Solicitação não encontrada.');
        $action=$input['action']??'';
        if($request['status']!=='pending'){
            if(($action==='approve'&&$request['status']==='approved')||($action==='reject'&&$request['status']==='rejected')){$pdo->commit();return $request['player_id']!==null?(int)$request['player_id']:null;}
            throw new DomainException('Esta solicitação já foi conferida.');
        }
        if($action==='reject'){
            $reason=playerRegistrationText($input,'reason');if(mb_strlen($reason)<3||mb_strlen($reason)>500)throw new DomainException('Informe o motivo da recusa, com 3 a 500 caracteres.');
            $pdo->prepare("UPDATE player_registration_requests SET status='rejected',password_hash=NULL,pending_username=NULL,reviewed_by=?,review_reason=?,reviewed_at=? WHERE id=?")->execute([$actor,$reason,playerRegistrationNow(),$id]);$pdo->commit();return null;
        }
        if($action!=='approve')throw new DomainException('Ação inválida.');
        if(($input['confirm_identity']??'')!=='1')throw new DomainException('Confirme a identidade antes de aprovar.');
        $mode=$input['mode']??'';if(!in_array($mode,['new','existing'],true))throw new DomainException('Escolha criar um jogador ou vincular um cadastro existente.');
        $target=(int)($input['player_id']??0);
        if($request['invited_player_id']!==null&&($mode!=='existing'||$target!==(int)$request['invited_player_id']))throw new DomainException('Este convite pertence a outro jogador.');
        $q=$pdo->prepare('SELECT id FROM project_users WHERE username=? OR email=? LIMIT 1');$q->execute([$request['username'],$request['username'].'@local.player']);if($q->fetchColumn())throw new DomainException('O usuário solicitado já foi utilizado. Recuse esta solicitação e peça outra com um novo usuário.');
        if(empty($request['password_hash']))throw new DomainException('Solicitação sem credencial válida.');
        $player=null;
        if($mode==='existing'){
            $q=$pdo->prepare('SELECT * FROM players WHERE id=? FOR UPDATE');$q->execute([$target]);$player=$q->fetch(PDO::FETCH_ASSOC);
            if(!$player||$player['status']!=='active'||$player['user_id']!==null)throw new DomainException('Selecione um jogador ativo que ainda não tenha uma conta.');
            if($player['participant_id']&&playerParticipantsAvailable($pdo)){$q=$pdo->prepare('SELECT user_id FROM participants WHERE id=? FOR UPDATE');$q->execute([$player['participant_id']]);if($q->fetchColumn())throw new DomainException('Esta pessoa já possui uma conta. Gerencie o acesso pelo cadastro existente.');}
        }else{
            // Lock and recheck the roster immediately before allocating a shirt and an active slot.
            $pdo->query("SELECT id FROM players WHERE status='active' FOR UPDATE")->fetchAll();
            if(($error=playerValidateActiveRoster($pdo,'active',null))!==null)throw new DomainException($error);
            $position=(int)($input['position_id']??0);$q=$pdo->prepare("SELECT id FROM player_positions WHERE id=? AND status='active'");$q->execute([$position]);if(!$q->fetchColumn())throw new DomainException('Defina uma posição principal ativa para o novo jogador.');
            $shirt=$input['shirt_number']??'';if(!is_scalar($shirt)||!preg_match('/^[1-9][0-9]?$/D',(string)$shirt))throw new DomainException('Escolha uma camisa de 1 a 99.');$shirt=(int)$shirt;
            if(($error=playerValidateShirtNumber($pdo,$shirt,null,'active'))!==null)throw new DomainException($error);
            $q=$pdo->prepare("SELECT whatsapp,name FROM players WHERE status='active'");$q->execute();foreach($q->fetchAll(PDO::FETCH_ASSOC)as$existing){
                if((preg_replace('/\D/','',(string)$existing['whatsapp'])===$request['whatsapp']||mb_strtolower(trim($existing['name']))===mb_strtolower(trim($request['name'])))&&($input['confirm_distinct_player']??'')!=='1')throw new DomainException('Há um jogador com o mesmo nome ou WhatsApp. Confira se deve vincular o cadastro existente ou confirme que são pessoas diferentes.');
            }
        }
        $name=$player['name']??$request['name'];
        $pdo->prepare("INSERT INTO project_users(name,email,username,password,must_change_password,role,status) VALUES(?,?,?,?,0,'PLAYER','active')")->execute([mb_substr($name,0,100),$request['username'].'@local.player',$request['username'],$request['password_hash']]);$userId=(int)$pdo->lastInsertId();
        if($player){
            $participant=playerSyncParticipant($pdo,$player['participant_id']?(int)$player['participant_id']:null,$userId,$player['name'],$player['nickname']??'',$player['whatsapp']??null,$player['birth_date']??null,'active');
            $pdo->prepare('UPDATE players SET user_id=?,participant_id=? WHERE id=?')->execute([$userId,$participant,$target]);
        }else{
            $participant=playerSyncParticipant($pdo,null,$userId,$request['name'],$request['nickname']??'',$request['whatsapp'],$request['birth_date'],'active');
            $pdo->prepare("INSERT INTO players(participant_id,user_id,name,nickname,whatsapp,position_id,shirt_number,birth_date,dominant_foot,roster_status,status) VALUES(?,?,?,?,?,?,?,?,?,?,'active')")->execute([$participant,$userId,$request['name'],playerNicknameValue($request['nickname']??'',$request['name']),$request['whatsapp'],$position,$shirt,$request['birth_date'],$request['dominant_foot'],null]);$target=(int)$pdo->lastInsertId();
        }
        $pdo->prepare("UPDATE player_registration_requests SET status='approved',password_hash=NULL,pending_username=NULL,player_id=?,reviewed_by=?,reviewed_at=? WHERE id=?")->execute([$target,$actor,playerRegistrationNow(),$id]);$pdo->commit();return $target;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
function playerRegistrationCreateInvite(PDO $pdo,int $playerId,int $actor): string
{
    playerRegistrationAdmin($pdo,$actor);$lock=playerRegistrationLock($pdo);
    try{
        $pdo->beginTransaction();$q=$pdo->prepare('SELECT user_id,status FROM players WHERE id=? FOR UPDATE');$q->execute([$playerId]);$player=$q->fetch(PDO::FETCH_ASSOC);
        if(!$player||$player['status']!=='active'||$player['user_id']!==null)throw new DomainException('Convide um jogador ativo que ainda não tenha acesso.');
        $pdo->prepare('UPDATE player_registration_invitations SET revoked_at=? WHERE player_id=? AND used_at IS NULL AND revoked_at IS NULL')->execute([playerRegistrationNow(),$playerId]);
        $token=bin2hex(random_bytes(32));$expires=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('+7 days')->format('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO player_registration_invitations(player_id,token_hash,created_by,expires_at,created_at) VALUES(?,?,?,?,?)')->execute([$playerId,hash('sha256',$token),$actor,$expires,playerRegistrationNow()]);$pdo->commit();return $token;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
