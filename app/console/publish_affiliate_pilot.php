<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['project-id:','slug:','owner-hash:','apply']);$root=dirname(__DIR__,2);
foreach(['ROOT_PATH'=>$root,'PROJECTS_PATH'=>$root.'/projects','BASES_PATH'=>$root.'/bases','STORAGE_PATH'=>$root.'/storage']as$key=>$value)define($key,$value);
$config=require $root.'/env/env.production.php';require_once $root.'/app/helpers/environment.php';require_once $root.'/app/helpers/base_manifest.php';
require_once $root.'/app/services/projects/ProjectProvisioner.php';require_once $root.'/app/services/projects/ProjectAffiliatePilotInstaller.php';
$id=filter_var($options['project-id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$slug=$options['slug']??'';$owner=$options['owner-hash']??'';
if(!$id||!is_string($slug)||!preg_match('/^[a-z0-9-]{3,60}$/D',$slug)||!is_string($owner)||!preg_match('/^[a-f0-9]{64}$/D',$owner))throw new InvalidArgumentException('Informe ID, slug e SHA-256 do e-mail do proprietario confirmado.');
$connect=static fn(array $d):PDO=>new PDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$core=$connect($config['db']);$q=$core->prepare("SELECT p.*,b.slug AS base_slug FROM projects p JOIN bases b ON b.id=p.base_id WHERE p.id=? AND p.slug=? AND p.status='active'");$q->execute([$id,$slug]);$project=$q->fetch(PDO::FETCH_ASSOC);
if(!$project||$project['base_slug']!=='marketing'||!hash_equals($owner,hash('sha256',strtolower($project['owner_email'])))||$project['path']!=='/projects/'.$slug)throw new RuntimeException('Identidade do projeto divergente.');
$path=PROJECTS_PATH.'/'.$slug;if(is_link($path)||realpath(dirname($path))!==realpath(PROJECTS_PATH))throw new RuntimeException('Caminho invalido.');
$manifest=json_decode((string)file_get_contents($path.'/project.json'),true,512,JSON_THROW_ON_ERROR);
if((int)$manifest['id']!==$id||$manifest['slug']!==$slug||!hash_equals($owner,hash('sha256',strtolower($manifest['owner_email']??''))))throw new RuntimeException('Manifesto divergente.');
$db=ProjectDatabaseConfig::load($path.'/app/config/database.php',PROJECTS_PATH);if($db['name']!==ProjectProvisioner::projectDatabaseName($slug)||$db['host']!==$config['project_db']['host']||$db['name']===$config['db']['name'])throw new RuntimeException('Banco divergente.');
$pdo=$connect($db);if((int)$pdo->query("SELECT COUNT(*) FROM project_users WHERE role='ADMIN' AND status='active'")->fetchColumn()<1)throw new RuntimeException('Configure primeiro o acesso do proprietario.');
$lock=fopen(sys_get_temp_dir().'/affiliate-publish-'.hash('sha256',$path).'.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Publicacao ja em execucao.');
if(!isset($options['apply'])){echo 'READY: projeto '.$id.' / '.$slug.'; identidade e banco confirmados; sem alteracoes.'.PHP_EOL;exit;}
ProjectAffiliatePilotInstaller::install($pdo,$path);
foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$table){if(!preg_match('/^[a-z_]+$/D',$table))throw new RuntimeException('Tabela inesperada.');foreach($pdo->query('CHECK TABLE `'.$table.'` QUICK')->fetchAll(PDO::FETCH_ASSOC)as$row)if($row['Msg_type']==='error'||($row['Msg_type']==='status'&&$row['Msg_text']!=='OK'))throw new RuntimeException('Tabela sem integridade: '.$table);}
echo 'PASS: piloto atualizado; autenticacao vinculada; credenciais preservadas; somente previas locais.'.PHP_EOL;
