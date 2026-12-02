<?php
declare(strict_types=1);

/** Local-only, reversible retirement of the former shared project identity. */
final class LegacyProjectAccount
{
    public function __construct(private PDO $pdo,private array $config,private string $root){}

    private function candidate(): string
    {
        $environment=$this->config['app']['environment']??'';
        $host=strtolower((string)parse_url($this->config['app_url']??'',PHP_URL_HOST));
        $local=in_array($environment,['local','development','laboratory'],true)||($environment===''&&in_array($host,['localhost','127.0.0.1','[::1]'],true));
        if(!$local)throw new DomainException('Esta operação exige ambiente local.');
        $legacy=$this->config['project_db']['user']??'';
        $protected=[$this->config['db']['user']??'', $this->config['project_provisioner']['user']??'', $this->config['project_db']['admin_user']??''];
        if(!is_string($legacy)||!preg_match('/^[a-zA-Z0-9_]{1,32}$/D',$legacy)||strtolower($legacy)==='root'||in_array($legacy,$protected,true)
            ||($this->config['project_db']['host']??null)!==($this->config['db']['host']??null))throw new DomainException('A conta legada não pode ser distinguida com segurança do Core ou provisionador.');
        return $legacy;
    }

    private function accounts(string $user): array
    {
        $stmt=$this->pdo->prepare('SELECT Host,account_locked FROM mysql.user WHERE User=?');$stmt->execute([$user]);return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function inspect(): array
    {
        $user=$this->candidate();$accounts=$this->accounts($user);$blockers=[];$known=[];$catalog=[];
        foreach($accounts as$account){
            $grants=$this->pdo->query('SHOW GRANTS FOR '.$this->pdo->quote($user).'@'.$this->pdo->quote($account['Host']))->fetchAll(PDO::FETCH_COLUMN);
            foreach($grants as$grant){
                if(!preg_match('/^GRANT (.+) ON (.+) TO /',$grant,$m)||($m[2]==='*.*'&&$m[1]!=='USAGE')||($m[2]!=='*.*'&&!str_ends_with($m[2],'.*')))$blockers[]='unexpected_global_role_or_table_grant';
            }
        }
        $projects=$this->pdo->query('SELECT id,slug,path FROM projects ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        foreach($projects as$p){
            $slug=$p['slug'];$catalog[$slug]=true;
            if(!preg_match('/^[a-z0-9-]{3,60}$/D',$slug)||$p['path']!=='/projects/'.$slug){$blockers[]='project_path_unverified';continue;}
            try{
                $path=$this->root.'/projects/'.$slug;
                $db=ProjectDatabaseConfig::load($path.'/app/config/database.php',$this->root.'/projects');
                if($db['host']!==($this->config['project_db']['host']??null)||$db['name']!==ProjectProvisioner::projectDatabaseName($slug))throw new RuntimeException('Alvo divergente.');
                $known[$db['name']]=true;
                if($db['user']===$user||!ProjectDatabaseService::isolated($db))$blockers[]='project_account_not_isolated';
                $file=$path.'/project.json';
                if(is_link($file)||!is_file($file)||filesize($file)>1048576)throw new RuntimeException('Metadados inválidos.');
                $meta=json_decode((string)file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
                if(!(new ProjectApiCredentials($this->pdo))->authorize((int)$p['id'],is_string($meta['core_api_key']??null)?$meta['core_api_key']:''))$blockers[]='project_api_key_not_migrated';
            }catch(Throwable $e){$blockers[]='project_configuration_unverified';}
        }
        if(!is_dir($this->root.'/projects')||is_link($this->root.'/projects'))$blockers[]='projects_directory_unverified';
        else foreach(scandir($this->root.'/projects')?:[]as$name){
            if($name==='.'||$name==='..')continue;$path=$this->root.'/projects/'.$name;
            if(is_link($path)||(is_dir($path)&&!isset($catalog[$name])))$blockers[]='uncatalogued_project_directory';
        }
        // Match schema grants using MySQL LIKE itself, including escaped underscores.
        // This avoids claiming that all schemas on the server belong to this catalog.
        $stmt=$this->pdo->prepare('SELECT DISTINCT s.SCHEMA_NAME FROM information_schema.schemata s JOIN mysql.db d ON s.SCHEMA_NAME LIKE d.Db WHERE d.User=?');$stmt->execute([$user]);
        $unknown=0;foreach($stmt->fetchAll(PDO::FETCH_COLUMN)as$schema)if(!isset($known[$schema]))$unknown++;
        if($unknown)$blockers[]='legacy_grants_cover_uncatalogued_schemas';
        $stmt=$this->pdo->prepare('SELECT COUNT(*) FROM information_schema.processlist WHERE USER=?');$stmt->execute([$user]);$connections=(int)$stmt->fetchColumn();
        if($connections)$blockers[]='legacy_connections_active';
        $locked=count(array_filter($accounts,static fn(array $a):bool=>$a['account_locked']==='Y'));
        return ['projects_checked'=>count($projects),'legacy_accounts'=>count($accounts),'locked_accounts'=>$locked,
            'active_legacy_connections'=>$connections,'uncatalogued_accessible_schemas'=>$unknown,'blockers'=>array_values(array_unique($blockers)),
            'safe_to_lock'=>!$blockers,'already_locked'=>$locked===count($accounts)];
    }

    public function retire(int $actor): array
    {
        AgentPolicy::actor($this->pdo,$actor,true);$user=$this->candidate();
        $stmt=$this->pdo->prepare('SELECT GET_LOCK(?,0)');$stmt->execute(['core_project_credentials_migration']);
        if((int)$stmt->fetchColumn()!==1)throw new DomainException('Outra revisão de credenciais está ativa.');
        $changed=[];
        try{
            $report=$this->inspect();if(!$report['safe_to_lock'])throw new DomainException('Há consumidores ou permissões que exigem revisão antes do bloqueio.');
            AgentPolicy::actor($this->pdo,$actor,true);
            foreach($this->accounts($user)as$account){
                if($account['account_locked']==='Y')continue;
                $this->pdo->exec('ALTER USER '.$this->pdo->quote($user).'@'.$this->pdo->quote($account['Host']).' ACCOUNT LOCK');$changed[]=$account['Host'];
            }
            if($changed)$this->pdo->prepare("INSERT INTO project_logs(project_id,action,message,level) VALUES(NULL,'legacy_account_locked',?,'warning')")->execute(['Conta compartilhada local bloqueada; variantes: '.count($changed).'; SUPER_ADMIN #'.$actor]);
            return $this->inspect();
        }catch(Throwable $e){
            foreach($changed as$host)$this->pdo->exec('ALTER USER '.$this->pdo->quote($user).'@'.$this->pdo->quote($host).' ACCOUNT UNLOCK');
            throw new RuntimeException('Bloqueio não concluído. Confira o diagnóstico; credenciais não foram exibidas.');
        }finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['core_project_credentials_migration']);}
    }
}
