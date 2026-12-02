<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    require dirname(__DIR__).'/bootstrap/console.php';
    $apply=in_array('--apply',$argv,true);$actor=0;
    foreach($argv as $arg)if(str_starts_with($arg,'--actor='))$actor=filter_var(substr($arg,8),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
    $projects=$pdo->query("SELECT id,slug,path FROM projects WHERE status<>'deleted' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    if(!$apply){foreach($projects as$p)echo '#'.(int)$p['id'].': revisar banco e chave de integração'.PHP_EOL;echo "Somente verificação. Use --apply --actor=ID para migrar.\n";exit;}
    AgentPolicy::actor($pdo,$actor,true);
    $lock=$pdo->prepare('SELECT GET_LOCK(?,0)');$lock->execute(['core_project_credentials_migration']);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Outra migração está ativa.');
    try{
        $service=ProjectDatabaseService::fromConfig($config);
        foreach($projects as$p){
            if(!preg_match('/^[a-z0-9-]{3,60}$/D',$p['slug'])||$p['path']!=='/projects/'.$p['slug'])throw new RuntimeException('Projeto exige revisão de caminho.');
            $path=PROJECTS_PATH.'/'.$p['slug'];$dbFile=$path.'/app/config/database.php';$metaFile=$path.'/project.json';
            $before=ProjectDatabaseConfig::load($dbFile,PROJECTS_PATH);
            $metadata=is_file($metaFile)?file_get_contents($metaFile):false;
            if($metadata===false||is_link($metaFile)||!is_array(json_decode($metadata,true)))throw new RuntimeException('Metadados exigem revisão.');
            // Keep a private recovery snapshot; never print or commit its secret content.
            $backup=STORAGE_PATH.'/private/project-credentials';
            if(!is_dir($backup)&&!mkdir($backup,0700,true))throw new RuntimeException('Backup indisponível.');
            if(is_link(STORAGE_PATH.'/private')||is_link($backup))throw new RuntimeException('Backup simbólico não permitido.');
            $snapshot=$backup.'/project-'.(int)$p['id'].'.json';
            if(!is_file($snapshot)){
                $handle=fopen($snapshot,'x');if(!$handle)throw new RuntimeException('Backup indisponível.');
                try{if(!chmod($snapshot,0600)||fwrite($handle,json_encode(['database'=>$before,'metadata'=>$metadata],JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Backup incompleto.');}finally{fclose($handle);}
            }
            $changed=$service->migrate($path,PROJECTS_PATH,ProjectProvisioner::projectDatabaseName($p['slug']));
            ProjectInstaller::syncFromDatabase($pdo,(int)$p['id']);
            $db=ProjectDatabaseConfig::load($dbFile,PROJECTS_PATH);
            if(!ProjectDatabaseService::isolated($db))throw new RuntimeException('Isolamento não confirmado.');
            $key=json_decode((string)file_get_contents($metaFile),true)['core_api_key']??'';
            if(!(new ProjectApiCredentials($pdo))->authorize((int)$p['id'],$key))throw new RuntimeException('Integração não confirmada.');
            $pdo->prepare("INSERT INTO project_logs(project_id,action,message,level) VALUES(?,'credentials_isolated',?,'info')")->execute([(int)$p['id'],'Credenciais exclusivas verificadas; executor SUPER_ADMIN #'.$actor]);
            echo '#'.(int)$p['id'].': '.($changed?'banco migrado':'banco já exclusivo').'; chave por projeto validada'.PHP_EOL;
        }
    }finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['core_project_credentials_migration']);}
}catch(Throwable $e){fwrite(STDERR,"Migração interrompida. Confira configurações, backup privado e provisionador. Não foram exibidas credenciais. Projetos concluídos permanecem migrados; o comando permite retomada.\n");exit(1);}
