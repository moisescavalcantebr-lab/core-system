<?php
declare(strict_types=1);
/** Signed navigation links identify a roster entry, never authenticate a user or record an answer. */
function matchPresenceGeneration(PDO $pdo):int{
 $generation=0;foreach(['project_data_audit','football_data_audit']as$table)if($pdo->query("SHOW TABLES LIKE '$table'")->fetchColumn())$generation=max($generation,(int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM `$table`")->fetchColumn());return $generation;
}
function matchPresenceKey(PDO $pdo,bool $create=false):?string{
 if($create){$pdo->prepare("INSERT INTO project_settings(setting_key,setting_value,setting_group) VALUES('system_match_presence_key',?,'system') ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute([bin2hex(random_bytes(32))]);}
 $q=$pdo->query("SELECT setting_value FROM project_settings WHERE setting_key='system_match_presence_key'");$key=$q->fetchColumn();return is_string($key)&&preg_match('/^[a-f0-9]{64}$/D',$key)?$key:null;
}
function matchPresenceToken(PDO $pdo,int $matchId,array $player,string $key,?int $generation=null):string{
 $body=rtrim(strtr(base64_encode(json_encode([$matchId,(int)$player['id'],(string)$player['created_at'],$generation??matchPresenceGeneration($pdo)],JSON_THROW_ON_ERROR)),'+/','-_'),'=');return $body.'.'.hash_hmac('sha256','presence-v1:'.PROJECT_URL.':'.$body,$key);
}
function matchPresenceTarget(PDO $pdo,string $token):?array{
 if(strlen($token)>512||!preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D',$token,$m)||!($key=matchPresenceKey($pdo))||!hash_equals(hash_hmac('sha256','presence-v1:'.PROJECT_URL.':'.$m[1],$key),$m[2]))return null;
 $json=base64_decode(strtr($m[1],'-_','+/'),true);$data=$json===false?null:json_decode($json,true);if(!is_array($data)||count($data)!==4||!is_int($data[0])||!is_int($data[1])||!is_string($data[2])||$data[3]!==matchPresenceGeneration($pdo))return null;
 $q=$pdo->prepare("SELECT p.id,p.user_id,p.status,p.created_at,u.status account_status,u.role account_role,u.must_change_password,m.id match_id FROM players p JOIN matches m ON m.id=? LEFT JOIN project_users u ON u.id=p.user_id WHERE p.id=?");$q->execute([$data[0],$data[1]]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row&&(string)$row['created_at']===$data[2]?$row:null;
}
function matchPresenceAccountAvailable(PDO $pdo,array $target):bool{
 if($target['status']!=='active'||!$target['user_id']||$target['account_status']!=='active'||!in_array($target['account_role'],['PLAYER','FINANCE'],true))return false;
 $q=$pdo->prepare('SELECT COUNT(*) FROM players WHERE user_id=?');$q->execute([$target['user_id']]);return (int)$q->fetchColumn()===1;
}
function matchPresenceRemember(string $token):void{$_SESSION['match_presence_return'][hash('sha256',PROJECT_URL)]=['token'=>$token,'expires'=>time()+1800];}
function matchPresenceForget():void{unset($_SESSION['match_presence_return'][hash('sha256',PROJECT_URL)]);}
function matchPresenceReturnUrl():?string{
 $pending=$_SESSION['match_presence_return'][hash('sha256',PROJECT_URL)]??null;if(!is_array($pending)||($pending['expires']??0)<time()||!is_string($pending['token']??null)||!preg_match('/^[A-Za-z0-9_-]+\.[a-f0-9]{64}$/D',$pending['token'])||strlen($pending['token'])>512){matchPresenceForget();return null;}return PROJECT_URL.'/presenca.php?t='.rawurlencode($pending['token']);
}
/** Shared match token grants navigation and roster search, never authentication. */
function matchPresenceSharedToken(PDO $pdo,array $match,string $key):string{
 $body=rtrim(strtr(base64_encode(json_encode(['match',(int)$match['id'],(string)$match['created_at'],matchPresenceGeneration($pdo)],JSON_THROW_ON_ERROR)),'+/','-_'),'=');
 return $body.'.'.hash_hmac('sha256','presence-match-v1:'.PROJECT_URL.':'.$body,$key);
}
function matchPresenceSharedTarget(PDO $pdo,string $token):?array{
 if(strlen($token)>512||!preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D',$token,$m)||!($key=matchPresenceKey($pdo))||!hash_equals(hash_hmac('sha256','presence-match-v1:'.PROJECT_URL.':'.$m[1],$key),$m[2]))return null;
 $data=json_decode((string)base64_decode(strtr($m[1],'-_','+/'),true),true);
 if(!is_array($data)||count($data)!==4||$data[0]!=='match'||!is_int($data[1])||!is_string($data[2])||$data[3]!==matchPresenceGeneration($pdo))return null;
 $q=$pdo->prepare('SELECT m.*,c.status competition_status FROM matches m JOIN competitions c ON c.id=m.competition_id WHERE m.id=?');$q->execute([$data[1]]);$match=$q->fetch(PDO::FETCH_ASSOC);
 return $match&&(string)$match['created_at']===$data[2]?$match:null;
}
function matchPresenceList(PDO $pdo,array $match,string $origin):string{
 if(!function_exists('footballPlanIsFree')||footballPlanIsFree())throw new DomainException('O acesso do jogador está disponível a partir do Plano Start.');
 if($match['status']!=='scheduled'||$match['competition_status']!=='active')throw new DomainException('Gere a lista de uma partida agendada em competição aberta.');
 if(!preg_match('~^https?://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D',$origin))throw new DomainException('Endereço do projeto inválido.');
 require_once APP_PATH.'/helpers/project_navigation_links.php';
 $token=matchPresenceSharedToken($pdo,$match,matchPresenceKey($pdo,true));$code=projectNavigationRegister(dirname(PROJECT_PATH,2),basename(PROJECT_PATH),$token,matchPresenceKey($pdo));
 $clean=static fn($v)=>preg_replace('/[\r\n]+/u',' ',(string)$v);
 return implode("\n",['*Confirmação de presença*',$clean($match['participant_a']).' × '.$clean($match['participant_b']?:'Adversário'),!empty($match['match_date'])?date('d/m/Y · H:i',strtotime($match['match_date'])):'Data e hora a definir',$clean($match['venue']?:'Local a definir'),'','Confirmar presença: '.$origin.'/p/'.$code,'','Busque seu nome, entre e responda Vou ou Não vou.']);
}
