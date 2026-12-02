<?php
declare(strict_types=1);

final class CoreRoleSetup
{
    public function __construct(private PDO $admin,private array $config,private string $root,private ?string $sourceRoot=null){}

    private function secret(string $path,#[SensitiveParameter] array $value,bool $webReadable): void
    {
        if(is_link($path))throw new RuntimeException('Credencial simbólica recusada.');
        $temp=tempnam(dirname($path),'.role-');
        if($temp===false)throw new RuntimeException('Arquivo de papel indisponível.');
        try{
            $text="<?php\ndeclare(strict_types=1);\nreturn ".var_export($value,true).";\n";
            if(file_put_contents($temp,$text)!==strlen($text))throw new RuntimeException('Credencial incompleta.');
            if($webReadable&&!chgrp($temp,'www-data'))throw new RuntimeException('Grupo do PHP indisponível.');
            if(!chmod($temp,$webReadable?0640:0600)||!rename($temp,$path))throw new RuntimeException('Credencial não publicada.');
        }finally{if(is_file($temp))unlink($temp);}
    }

    private function newRole(string $prefix,array &$created): array
    {
        $db=$this->config['db'];$db['user']=$prefix.bin2hex(random_bytes(8));$db['pass']=bin2hex(random_bytes(32));
        $this->admin->exec('CREATE USER '.$this->admin->quote($db['user'])."@'%' IDENTIFIED BY ".$this->admin->quote($db['pass']));$created[]=$db['user'];return $db;
    }

    public function apply(int $actor): array
    {
        $environment=$this->config['app']['environment']??'';$host=strtolower((string)parse_url($this->config['app_url']??'',PHP_URL_HOST));
        $local=in_array($environment,['local','laboratory','development'],true)||($environment===''&&in_array($host,['localhost','127.0.0.1','[::1]'],true));
        if(PHP_SAPI!=='cli'||!$local)throw new DomainException('Separação disponível somente no CLI local.');
        AgentPolicy::actor($this->admin,$actor,true);
        if(!empty($this->config['database_roles']['enabled']))return $this->verify();
        (new CoreSchemaMigration($this->admin,$this->sourceRoot??$this->root))->migrate(true);
        $core=$this->config['db']['name'];if(!preg_match('/^[a-zA-Z0-9_]+$/D',$core)||str_starts_with(strtolower($core),'project_'))throw new RuntimeException('Schema do Core inválido ou reservado a projetos.');
        $lock=$this->admin->prepare('SELECT GET_LOCK(?,0)');$lock->execute(['core_runtime_roles']);if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Outra separação está ativa.');
        $directory=$this->root.'/storage/private/core-roles';$created=[];$bridges=[];$changed=false;
        $env=$this->root.'/env/env.production.php';$original=(string)file_get_contents($env);
        try{
            if(is_link($this->root.'/storage/private')||is_link($directory))throw new RuntimeException('Diretório privado inválido.');
            if(!is_dir($directory)&&!mkdir($directory,0750,true))throw new RuntimeException('Diretório privado indisponível.');
            if(!chgrp($this->root.'/storage/private','www-data')||!chmod($this->root.'/storage/private',0750))throw new RuntimeException('Acesso ao diretório privado indisponível.');
            if(!chgrp($directory,'www-data')||!chmod($directory,0750))throw new RuntimeException('Grupo privado indisponível.');
            if(is_file($directory.'/maintenance.php')||is_file($directory.'/provisioner.php'))throw new RuntimeException('Há preparação anterior. Confira a recuperação antes de continuar.');
            $this->secret($directory.'/maintenance.php',$this->config['db'],false);
            $this->secret($directory.'/previous-environment.php',$this->config,false);
            $runtime=$this->newRole('mpw_cr_',$created);$provisioner=$this->newRole('mpw_cp_',$created);
            $partial=(bool)$this->admin->query('SELECT @@partial_revokes')->fetchColumn();
            $coreGrant=$partial?$core:str_replace('_','\\_',$core);
            $runtimeAccount=$this->admin->quote($runtime['user'])."@'%'";$adminAccount=$this->admin->quote($provisioner['user'])."@'%'";
            $this->admin->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$coreGrant.'`.* TO '.$runtimeAccount);
            $this->admin->exec('GRANT CREATE USER ON *.* TO '.$adminAccount);
            // Project schemas are an explicit namespace; delegation never covers Core users.
            if($partial)throw new RuntimeException('partial_revokes ativo exige provisionador com grants por banco; prepare esse modo antes da separação.');
            $this->admin->exec('GRANT ALL PRIVILEGES ON `project\\_%`.* TO '.$adminAccount.' WITH GRANT OPTION');
            foreach(CoreDatabaseRoles::BRIDGE_READ as$table)$this->admin->exec('GRANT SELECT ON `'.$core.'`.`'.$table.'` TO '.$adminAccount.' WITH GRANT OPTION');
            foreach(CoreDatabaseRoles::BRIDGE_WRITE as$table=>$privileges)$this->admin->exec('GRANT '.$privileges.' ON `'.$core.'`.`'.$table.'` TO '.$adminAccount.' WITH GRANT OPTION');
            $this->secret($directory.'/provisioner.php',$provisioner,true);
            $new=$this->config;$new['db']=$runtime;$new['project_provisioner']=['credentials_file'=>$directory.'/provisioner.php'];
            $new['database_roles']=['enabled'=>true,'maintenance_file'=>$directory.'/maintenance.php'];
            unset($new['project_db']['admin_user'],$new['project_db']['admin_pass'],$new['project_db']['admin_host'],$new['project_db']['admin_charset']);
            $manager=ProjectDatabaseService::fromConfig($new);
            $projects=$this->admin->query("SELECT id,slug,path FROM projects WHERE status<>'deleted' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            foreach($projects as$p){
                if(!preg_match('/^[a-z0-9-]{3,60}$/D',$p['slug'])||$p['path']!=='/projects/'.$p['slug'])throw new RuntimeException('Projeto requer revisão.');
                $path=$this->root.'/projects/'.$p['slug'];$db=ProjectDatabaseConfig::load($path.'/app/config/database.php',$this->root.'/projects');
                if($db['name']!==ProjectProvisioner::projectDatabaseName($p['slug']))throw new RuntimeException('Banco requer revisão.');
                $bridge=$manager->installBridge($path,$core,$db['name']);if($bridge)$bridges[]=[$path,$bridge['user'],$manager];
                $probe=CoreDatabaseRoles::connect(CoreDatabaseRoles::bridgeConfig($new,$path));$probe->query('SELECT 1 FROM project_access_tokens LIMIT 0');
            }
            CoreDatabaseRoles::connect($runtime)->query('SELECT 1 FROM core_users LIMIT 0');
            ProjectPrivateFile::replace($env,"<?php\ndeclare(strict_types=1);\nreturn ".var_export($new,true).";\n");$changed=true;
            $this->config=$new;$report=$this->verify();
            $this->admin->prepare("INSERT INTO project_logs(project_id,action,message,level) VALUES(NULL,'core_roles_separated',?,'warning')")->execute(['Runtime, manutenção e provisionamento separados; integrações por projeto: '.count($projects).'; SUPER_ADMIN #'.$actor]);
            return $report;
        }catch(Throwable $e){
            if($changed)ProjectPrivateFile::replace($env,$original);
            foreach($bridges as[$path,$user,$manager]){if(is_file($path.'/app/config/core_bridge.php'))unlink($path.'/app/config/core_bridge.php');$manager->discard($user);}
            foreach($created as$user)$this->admin->exec('DROP USER IF EXISTS '.$this->admin->quote($user)."@'%'");
            foreach(['maintenance.php','provisioner.php']as$file)if(is_file($directory.'/'.$file)&&!is_link($directory.'/'.$file))unlink($directory.'/'.$file);
            throw new RuntimeException('Separação não concluída. Ambiente anterior preservado; confira a preparação privada.');
        }finally{$this->admin->prepare('SELECT RELEASE_LOCK(?)')->execute(['core_runtime_roles']);}
    }

    public function verify(): array
    {
        $runtime=CoreDatabaseRoles::connect($this->config['db']);$grants=$runtime->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $global=false;$ddl=false;$partial=(bool)$runtime->query('SELECT @@partial_revokes')->fetchColumn();
        $core=$this->config['db']['name'];$expected='`'.($partial?$core:str_replace('_','\\_',$core)).'`.*';
        foreach($grants as$grant){if(!preg_match('/^GRANT (.+) ON (.+) TO /',$grant,$m))throw new RuntimeException('Papel não verificado.');
            if($m[2]==='*.*'&&$m[1]!=='USAGE')$global=true;
            if($m[2]==='*.*'&&$m[1]==='USAGE')continue;
            if($m[2]!==$expected||array_diff(array_map('trim',explode(',',$m[1])),['SELECT','INSERT','UPDATE','DELETE'])||str_contains($grant,'WITH GRANT OPTION'))$ddl=true;
        }
        if($global||$ddl)throw new RuntimeException('Runtime possui privilégios administrativos inesperados.');
        return ['runtime_global_privileges'=>false,'runtime_ddl'=>false,'runtime_core_read'=>true,'maintenance_cli_only'=>true,'roles_separated'=>true];
    }
}
