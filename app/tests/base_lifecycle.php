<?php
declare(strict_types=1);
if(PHP_SAPI==='cli-server'){
    $fixture=getenv('CORE_LIFECYCLE_FIXTURE');$uri=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
    if(!in_array($uri,['/web/admin/bases/index.php','/web/admin/bases/lifecycle.php','/web/admin/bases/retirements.php','/app/actions/bases/lifecycle.php','/app/actions/bases/delete.php','/app/actions/bases/toggle_protection.php'],true)){http_response_code(404);return;}
    require $fixture.$uri;return;
}
if(PHP_SAPI!=='cli')exit(1);
$source=dirname(__DIR__,2);
require $source.'/app/tests/database_config.php';
require $source.'/app/bootstrap/autoload.php';
require $source.'/app/helpers/base_manifest.php';
$c=coreTestConfig($source);$d=$c['db'];
$server=new PDO('mysql:host='.$d['host'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='test_base_lifecycle_'.bin2hex(random_bytes(6));$root=sys_get_temp_dir().'/'.$database;$checks=0;
function checkLife(bool $ok,string $message):void{global$checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function rejectLife(Closure $call,string $message):void{try{$call();}catch(DomainException){checkLife(true,$message);return;}throw new RuntimeException($message);}
function lifeBase(PDO $p,string $root,string $slug):int{
    $uid=md5('core-base:'.$slug);$p->prepare("INSERT INTO bases(name,slug,base_uid,preparation_status,publication_status,server_status,base_stage,is_protected) VALUES(?,?,?,'ready','published','published','published',1)")->execute([$slug,$slug,$uid]);$id=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO core_base_publications(base_uid,slug,state,changed_at) VALUES(?,?,'published',UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE slug=VALUES(slug)")->execute([$uid,$slug]);
    mkdir($root.'/'.$slug.'/app/database',0700,true);file_put_contents($root.'/'.$slug.'/app/database/schema.sql','-- fixture');file_put_contents($root.'/'.$slug.'/base.json',json_encode(['slug'=>$slug,'base_uid'=>$uid,'preparation_status'=>'ready','publication_status'=>'published']));return$id;
}
try{
    mkdir($root,0700);$server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $p=new PDO('mysql:host='.$d['host'].';dbname='.$database.';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $p->exec(file_get_contents($source.'/app/database/schema.sql'));(new CoreSchemaMigration($p,$source))->migrate(true);$p->exec('SET FOREIGN_KEY_CHECKS=1');
    $users=[];foreach(['SUPER_ADMIN','ADMIN','USER']as$role){$p->prepare('INSERT INTO core_users(name,email,password,role,status) VALUES(?,?,?,?,1)')->execute([$role,$role.'@example.invalid','unused',$role]);$users[$role]=(int)$p->lastInsertId();}
    $super=$users['SUPER_ADMIN'];$admin=$users['ADMIN'];$user=$users['USER'];$local=new BaseLifecycleService($p,$root,false);$remote=new BaseLifecycleService($p,$root,true,'https://server.example.invalid');
    $id=lifeBase($p,$root,'fixture-base');$uid=md5('core-base:fixture-base');
    rejectLife(fn()=>$local->change($user,$id,'testing'),'USER changed preparation');
    rejectLife(fn()=>$remote->change($admin,$id,'discontinue'),'ADMIN changed production');
    $local->change($admin,$id,'testing');$row=$p->query('SELECT * FROM bases WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
    checkLife($row['preparation_status']==='testing'&&$row['publication_status']==='published'&&$row['base_stage']==='published'&&(int)$row['is_protected']===0,'Opening laboratory changed publication');
    rejectLife(fn()=>$local->remove($super,$id),'Published local base deleted');
    rejectLife(fn()=>$local->change($super,$id,'publish'),'Testing base published');$local->change($admin,$id,'ready');$local->change($super,$id,'publish');
    $plan=(int)$p->query('SELECT id FROM plans LIMIT 1')->fetchColumn();
    $p->prepare("INSERT INTO projects(name,slug,owner_name,owner_email,base_id,plan_id,path,status) VALUES('Fixture','fixture-project','Owner','owner@example.invalid',?,?,'/projects/fixture-project','active')")->execute([$id,$plan]);$project=(int)$p->lastInsertId();
    $remote->change($super,$id,'discontinue');checkLife($p->query('SELECT status FROM projects WHERE id='.$project)->fetchColumn()==='active','Discontinuation affected existing project');
    rejectLife(fn()=>BaseLifecycleService::assertUpdatesAllowed($p,$id),'Discontinued base accepts updates');
    checkLife(!BaseLifecycleService::acceptsRelease($p,['slug'=>'fixture-base','base_uid'=>$uid]),'Discontinued base accepts deployment');
    rejectLife(fn()=>$remote->change($super,$id,'withdraw',['confirm_slug'=>'fixture-base']),'Active project allowed withdrawal');
    $p->exec("UPDATE projects SET status='blocked' WHERE id=".$project);
    rejectLife(fn()=>$remote->change($super,$id,'withdraw',['confirm_slug'=>'fixture-base']),'Inactive project allowed withdrawal');
    $remote->change($super,$id,'reactivate');checkLife((int)$p->query('SELECT showcase_status FROM bases WHERE id='.$id)->fetchColumn()===0,'Reactivation changed showcase');
    $p->exec('DELETE FROM projects WHERE id='.$project);$child=lifeBase($p,$root,'fixture-child');$p->exec('UPDATE bases SET cloned_from_id='.$id.' WHERE id='.$child);
    rejectLife(fn()=>$remote->change($super,$id,'withdraw',['confirm_slug'=>'fixture-base']),'Clone allowed withdrawal');$p->exec('UPDATE bases SET cloned_from_id=NULL WHERE id='.$child);
    $p->exec('CREATE TABLE fixture_dependency(id INT PRIMARY KEY,base_id INT UNSIGNED,FOREIGN KEY(base_id) REFERENCES bases(id) ON DELETE SET NULL) ENGINE=InnoDB');$p->exec('INSERT INTO fixture_dependency VALUES(1,'.$id.')');
    rejectLife(fn()=>$remote->change($super,$id,'withdraw',['confirm_slug'=>'fixture-base']),'Other FK dependency allowed withdrawal');$p->exec('DELETE FROM fixture_dependency');
    rejectLife(fn()=>$remote->change($super,$id,'withdraw',['confirm_slug'=>'wrong']),'Wrong confirmation accepted');
    $remote->change($super,$id,'withdraw',['confirm_slug'=>'fixture-base']);$receipt=$p->query("SELECT reference_code FROM core_base_publications WHERE base_uid='$uid'")->fetchColumn();checkLife(strlen($receipt)===65&&str_starts_with($receipt,$uid.'.'),'Invalid receipt');
    rejectLife(fn()=>$remote->remove($super,$id),'HTTP removal accepted');
    $remote->change($super,$id,'request_delete',['confirm_slug'=>'fixture-base']);checkLife(is_dir($root.'/fixture-base'),'Queue removed files immediately');
    $p->exec('INSERT INTO fixture_dependency VALUES(1,'.$id.')');rejectLife(fn()=>$remote->remove($super,$id,true),'Worker ignored new dependency');$p->exec('DELETE FROM fixture_dependency');
    $remote->remove($super,$id,true);$registry=$p->query("SELECT * FROM core_base_publications WHERE base_uid='$uid'")->fetch(PDO::FETCH_ASSOC);
    checkLife(!is_dir($root.'/fixture-base')&&is_file($root.'/'.$registry['backup_path'].'/.retirement.json')&&is_file($root.'/'.$registry['backup_path'].'/app/database/schema.sql'),'Recovery archive missing');checkLife($registry['state']==='removed'&&!(int)$p->query('SELECT COUNT(*) FROM bases WHERE id='.$id)->fetchColumn(),'Removal did not persist tombstone');
    checkLife(!BaseLifecycleService::acceptsRelease($p,['slug'=>'fixture-base','base_uid'=>$uid]),'Removed base resurrected by deployment');
    checkLife(!BaseLifecycleService::acceptsRelease($p,['slug'=>'fixture-base','base_uid'=>str_repeat('a',32)]),'Reused slug bypassed tombstone');
    $id=lifeBase($p,$root,'fixture-base');
    rejectLife(fn()=>$local->change($super,$id,'confirm_unpublished',['confirm_slug'=>'fixture-base','server_name'=>'server','confirmed'=>'1','reference_code'=>str_repeat('b',32).'.'.str_repeat('c',32)]),'Receipt from another base accepted');
    rejectLife(fn()=>$local->change($admin,$id,'confirm_unpublished',['confirm_slug'=>'fixture-base','server_name'=>'server','confirmed'=>'1','reference_code'=>$receipt]),'ADMIN confirmed retirement');
    $local->change($super,$id,'confirm_unpublished',['confirm_slug'=>'fixture-base','server_name'=>'server','confirmed'=>'1','reference_code'=>$receipt]);$local->remove($super,$id);checkLife(!is_dir($root.'/fixture-base'),'Confirmed local removal failed');
    $never=lifeBase($p,$root,'fixture-never');$p->exec("UPDATE bases SET publication_status='never',base_stage='laboratory' WHERE id=$never");$p->exec("UPDATE core_base_publications SET state='never' WHERE slug='fixture-never'");$local->remove($super,$never);checkLife(!is_dir($root.'/fixture-never'),'Ready unpublished base cannot be removed');
    $matrix=(int)$p->query("SELECT id FROM bases WHERE slug='base'")->fetchColumn();rejectLife(fn()=>$remote->change($super,$matrix,'discontinue'),'Matrix changed');
    $p->exec('UPDATE core_users SET status=0 WHERE id='.$super);rejectLife(fn()=>$remote->change($super,$child,'discontinue'),'Blocked actor changed lifecycle');$p->exec('UPDATE core_users SET status=1 WHERE id='.$super);
    $before=$p->query('SELECT server_status FROM bases WHERE id='.$child)->fetchColumn();$p->exec('RENAME TABLE core_base_lifecycle_events TO fixture_audit');
    try{$remote->change($super,$child,'discontinue');throw new RuntimeException('Missing audit accepted');}catch(PDOException){checkLife($p->query('SELECT server_status FROM bases WHERE id='.$child)->fetchColumn()===$before,'State persisted without audit');}finally{$p->exec('RENAME TABLE fixture_audit TO core_base_lifecycle_events');}
    checkLife((int)$p->query('SELECT COUNT(*) FROM core_base_lifecycle_events')->fetchColumn()>8,'Audit events missing');
    require __DIR__.'/base_lifecycle_http_checks.php';
    echo "OK: $checks lifecycle checks in disposable database.\n";
}finally{
    if($p??null){$p->exec('SELECT RELEASE_ALL_LOCKS()');$p=null;}$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if(is_dir($root)){ $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($items as$item){$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());}rmdir($root);}
}
