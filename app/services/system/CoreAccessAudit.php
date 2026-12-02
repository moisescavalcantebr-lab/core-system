<?php
declare(strict_types=1);

/** Manual administrator diagnostic. Not exposed as an agent capability or HTTP route. */
final class CoreAccessAudit
{
    public function __construct(private PDO $core, private array $config, private string $root, private ?Closure $connect=null) {}

    private function connection(#[SensitiveParameter] array $db): PDO
    {
        foreach(['host','user','pass']as$key)if(!is_string($db[$key]??null))throw new RuntimeException('Configuração incompleta.');
        if(!preg_match('/^[a-zA-Z0-9_.:\[\]-]+$/D',$db['host']))throw new RuntimeException('Host inválido.');
        return $this->connect ? ($this->connect)($db) : new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3]);
    }

    public static function summarizeGrants(array $grants, string $coreDatabase): array
    {
        $out=['global_admin'=>false,'global_data'=>false,'grant_option'=>false,'roles_pending'=>false,'schema_grants'=>0];
        foreach($grants as $grant){
            if(!is_string($grant) || !preg_match('/^GRANT (.+) ON (.+) TO /',$grant,$m)){$out['roles_pending']=true;continue;}
            $privileges=array_map('trim',explode(',',$m[1]));
            $out['grant_option']=$out['grant_option']||str_contains($grant,'WITH GRANT OPTION');
            if($m[2]==='*.*'){
                $out['global_admin']=$out['global_admin']||(bool)array_intersect($privileges,['ALL PRIVILEGES','CREATE USER','SUPER','SYSTEM_USER','FILE','SHUTDOWN','SYSTEM_VARIABLES_ADMIN']);
                $out['global_data']=$out['global_data']||(bool)array_intersect($privileges,['ALL PRIVILEGES','SELECT','INSERT','UPDATE','DELETE','CREATE','DROP']);
            }elseif(!str_starts_with(str_replace('`','',$m[2]),$coreDatabase.'.'))$out['schema_grants']++;
        }
        // Raw grants can include principals and credential material on older servers.
        // Only these booleans/counts leave this method.
        return $out;
    }

    private function canSelect(PDO $connection,string $database,string $table): ?bool
    {
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$database)||!in_array($table,['core_users','project_users'],true))return null;
        try{$connection->query('SELECT 1 FROM `'.$database.'`.`'.$table.'` LIMIT 0');return true;}
        catch(PDOException $e){return in_array((int)($e->errorInfo[1]??0),[1044,1142,1143],true)?false:null;}
    }

    public function collect(): array
    {
        $stmt=$this->core->query('SELECT id,slug,path FROM projects ORDER BY id LIMIT 101');
        $projects=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($projects)>100)throw new RuntimeException('Auditoria limitada a 100 projetos; planeje execução segmentada.');
        $identities=['core_runtime'=>$this->config['db']??[],'project_runtime'=>$this->config['project_db']??[]];
        $p=$this->config['project_db']??[];
        if(!empty($p['admin_user']))$identities['provisioner']=['host'=>$p['admin_host']??$p['host'],'user'=>$p['admin_user'],'pass'=>$p['admin_pass']??$p['pass']];
        $targets=[];$projectNotes=[];
        foreach($projects as $project){
            $slug=$project['slug'];$label='project_'.(int)$project['id'];
            if(!preg_match('/^[a-z0-9-]{3,150}$/D',$slug)||$project['path']!=='/projects/'.$slug){$projectNotes[$label]='path_rejected';continue;}
            try{
                $db=ProjectDatabaseConfig::load($this->root.'/projects/'.$slug.'/app/config/database.php',$this->root.'/projects');
                $targets[$label]=$db;$identities[$label]=$db;
                $projectNotes[$label]='literal_config_read_without_execution';
            }catch(Throwable $e){$projectNotes[$label]='config_unavailable_or_not_literal';}
        }
        $coreDb=(string)($this->config['db']['name']??'');$results=[];
        foreach($identities as $label=>$db){
            try{
                $connection=$this->connection($db);
                $grants=self::summarizeGrants($connection->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN),$coreDb);
                $access=[];
                $access['core']=($db['host']??null)===($this->config['db']['host']??null)?$this->canSelect($connection,$coreDb,'core_users'):null;
                foreach($targets as $target=>$targetDb)$access[$target]=($db['host']??null)===$targetDb['host']?$this->canSelect($connection,$targetDb['name'],'project_users'):null;
                $same=[];
                foreach($identities as $other=>$otherDb)if($other!==$label && ($db['host']??null)===($otherDb['host']??null) && ($db['user']??null)===($otherDb['user']??null))$same[]=$other;
                $results[$label]=['connected'=>true,'privileges'=>$grants,'select_access'=>$access,'same_configured_identity'=>$same];
            }catch(Throwable $e){$results[$label]=['connected'=>false,'reason'=>$e instanceof PDOException&&(int)($e->errorInfo[1]??0)===3118?'account_locked':'connection_or_grants_unavailable'];}
        }
        return ['version'=>1,'generated_at'=>gmdate('c'),'identities'=>$results,'project_config_status'=>$projectNotes,
            'limitations'=>['Somente SHOW GRANTS e SELECT sem linhas. Nenhuma escrita, DDL ou mudança de permissão.',
                'SELECT false indica bloqueio confirmado; null indica teste inconclusivo ou host diferente.',
                'Permissões de escrita são inferidas dos GRANTs, sem executar operações destrutivas.',
                'Papéis MySQL não expandidos exigem validação adicional. Acesso ao sistema de arquivos não é isolado por esta ferramenta.',
                'Credenciais, nomes de contas, hosts, bancos e GRANTs brutos não são exportados.']];
    }
}
