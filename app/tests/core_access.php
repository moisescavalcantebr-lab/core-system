<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap/autoload.php';
$fixture=sys_get_temp_dir().'/core_access_'.bin2hex(random_bytes(6));
$checks=0;
function accessCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function accessReject(Closure $call,string $message):void{try{$call();}catch(RuntimeException $e){accessCheck(true,$message);return;}throw new RuntimeException($message);}
final class AccessFixtureStatement extends PDOStatement
{
    public function __construct(private array $rows){}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
final class AccessFixturePdo extends PDO
{
    public function __construct(private string $role,private bool $unavailable=false){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false
    {
        if($this->unavailable)throw new PDOException('SECRET_DRIVER_ERROR');
        if($query==='SELECT id,slug,path FROM projects ORDER BY id LIMIT 101')return new AccessFixtureStatement([
            ['id'=>1,'slug'=>'fixture-one','path'=>'/projects/fixture-one'],['id'=>2,'slug'=>'fixture-two','path'=>'/projects/fixture-two']]);
        if($query==='SHOW GRANTS')return new AccessFixtureStatement($this->role==='core'?
            ['GRANT SELECT, CREATE USER ON *.* TO `SECRET_ACCOUNT`@`SECRET_HOST` WITH GRANT OPTION']:
            ['GRANT USAGE ON *.* TO `SECRET_ACCOUNT`@`SECRET_HOST`','GRANT ALL PRIVILEGES ON `SECRET_DATABASE`.* TO `SECRET_ACCOUNT`@`SECRET_HOST`']);
        if(preg_match('/^SELECT 1 FROM `[a-zA-Z0-9_]+`\.`(core_users|project_users)` LIMIT 0$/D',$query,$m)){
            if($m[1]==='core_users'&&$this->role!=='core'){$e=new PDOException('SECRET_ACCESS_DENIED');$e->errorInfo=['42000',1142,'SECRET_ACCESS_DENIED'];throw $e;}
            return new AccessFixtureStatement([]);
        }
        throw new RuntimeException('Consulta inesperada no diagnóstico.');
    }
}
try{
    mkdir($fixture,0700);
    $db=['host'=>'fixture-host','name'=>'SECRET_DATABASE','user'=>'SECRET_ACCOUNT','pass'=>"SECRET_PASSWORD_'\\\n",'charset'=>'utf8mb4'];
    $literal='<?php declare(strict_types=1); return '.var_export($db,true).';';
    accessCheck(ProjectDatabaseConfig::parse($literal)===$db,'Array literal alterado.');
    accessCheck(ProjectDatabaseConfig::parse('<?php return array("host"=>"fixture-host","name"=>"fixture_db","user"=>"fixture","pass"=>"hello\\q",);')['pass']==='hello\\q','Escape desconhecido foi alterado.');
    accessCheck(ProjectDatabaseConfig::parse('<?php return ["host"=>"fixture-host","name"=>"fixture_db","user"=>"fixture","pass"=>"hello\\nworld"];')['pass']==="hello\nworld",'Escape de string não preservado.');
    foreach([
        '<?php file_put_contents('.var_export($fixture.'/executed',true).',"bad"); return [];',
        $literal.' file_put_contents('.var_export($fixture.'/executed',true).',"bad");',
        '<?php return ["host"=>getenv("DB_HOST")];',
        '<?php return ["host"=>"fixture-host","name"=>"fixture_db","user"=>"fixture","pass"=>"$secret"];',
        '<?php return ["host"=>"fixture-host","host"=>"other"];',
        '<?php return ["host"=>"fixture-host","name"=>"db;port=1","user"=>"fixture","pass"=>""];',
        '<?php return ["host"=>"fixture-host;port=1","name"=>"fixture_db","user"=>"fixture","pass"=>""];',
    ]as$bad)accessReject(fn()=>ProjectDatabaseConfig::parse($bad),'Configuração executável ou inválida foi aceita.');
    accessCheck(!file_exists($fixture.'/executed'),'Leitura executou código de projeto.');
    ProjectPrivateFile::replace($fixture.'/private.json','first');
    accessCheck((fileperms($fixture.'/private.json')&0004)!==0,'Novo arquivo CLI ficou ilegível para o processo web.');
    chmod($fixture.'/private.json',0640);$privateOwner=fileowner($fixture.'/private.json');
    ProjectPrivateFile::replace($fixture.'/private.json','second');clearstatcache(true,$fixture.'/private.json');
    accessCheck((fileperms($fixture.'/private.json')&0777)===0640&&fileowner($fixture.'/private.json')===$privateOwner,'Substituição alterou permissões ou proprietário de arquivo restrito.');
    symlink($fixture.'/private.json',$fixture.'/private-link.json');
    accessReject(fn()=>ProjectPrivateFile::replace($fixture.'/private-link.json','bad'),'Gravação privada seguiu link.');
    foreach(['fixture-one','fixture-two']as$slug){mkdir($fixture.'/projects/'.$slug.'/app/config',0700,true);file_put_contents($fixture.'/projects/'.$slug.'/app/config/database.php',$literal);}
    accessCheck(ProjectDatabaseConfig::load($fixture.'/projects/fixture-one/app/config/database.php',$fixture.'/projects')===$db,'Configuração válida foi bloqueada.');
    symlink($fixture.'/projects/fixture-one/app',$fixture.'/projects/fixture-two/linked-app');
    accessReject(fn()=>ProjectDatabaseConfig::load($fixture.'/projects/fixture-two/linked-app/config/database.php',$fixture.'/projects'),'Caminho fora do layout aceito.');
    rename($fixture.'/projects/fixture-two/app',$fixture.'/projects/fixture-two/saved-app');
    symlink($fixture.'/projects/fixture-one/app',$fixture.'/projects/fixture-two/app');
    accessReject(fn()=>ProjectDatabaseConfig::load($fixture.'/projects/fixture-two/app/config/database.php',$fixture.'/projects'),'Link em diretório aceito.');
    unlink($fixture.'/projects/fixture-two/app');rename($fixture.'/projects/fixture-two/saved-app',$fixture.'/projects/fixture-two/app');
    file_put_contents($fixture.'/projects/fixture-two/app/config/database.php',str_repeat(' ',16385));
    accessReject(fn()=>ProjectDatabaseConfig::load($fixture.'/projects/fixture-two/app/config/database.php',$fixture.'/projects'),'Arquivo excessivo foi aceito.');
    file_put_contents($fixture.'/projects/fixture-two/app/config/database.php',$literal);
    $config=['db'=>array_replace($db,['user'=>'core']),'project_db'=>$db];
    $report=(new CoreAccessAudit(new AccessFixturePdo('core'),$config,$fixture,static fn(array $cfg)=>new AccessFixturePdo($cfg['user']==='core'?'core':'project')))->collect();
    accessCheck($report['identities']['core_runtime']['privileges']['global_admin'],'Privilégios globais não detectados.');
    accessCheck($report['identities']['project_runtime']['select_access']['core']===false,'Acesso negado não identificado.');
    accessCheck($report['identities']['project_1']['select_access']['project_2']===true,'Acesso entre projetos não detectado.');
    accessCheck(in_array('project_2',$report['identities']['project_1']['same_configured_identity'],true),'Identidade compartilhada não detectada.');
    accessCheck(!str_contains(json_encode($report),'SECRET_'),'Diagnóstico vazou dados confidenciais.');
    $none=CoreAccessAudit::summarizeGrants(['GRANT USAGE ON *.* TO `u`@`h`'],'fixture');
    accessCheck(!$none['global_admin']&&!$none['global_data'],'USAGE classificado como privilégio global efetivo.');
    accessCheck(CoreAccessAudit::summarizeGrants(['GRANT `role` TO `u`@`h`'],'fixture')['roles_pending'],'Papel não expandido foi tratado como validado.');
    $failed=(new CoreAccessAudit(new AccessFixturePdo('core'),$config,$fixture,static fn(array $cfg)=>new AccessFixturePdo('project',true)))->collect();
    accessCheck(!$failed['identities']['project_1']['connected']&&!str_contains(json_encode($failed),'SECRET_'),'Erro de conexão vazou dados.');
    echo "PASS: {$checks} verificações de configuração literal, rejeição de código/links, permissões, isolamento e filtragem. Sem banco real.\n";
}finally{
    if(is_dir($fixture)){
        $remove=static function(string $dir)use(&$remove):void{foreach(scandir($dir)?:[]as$name){if($name==='.'||$name==='..')continue;$path=$dir.'/'.$name;if(is_dir($path)&&!is_link($path))$remove($path);else unlink($path);}rmdir($dir);};$remove($fixture);
    }
}
