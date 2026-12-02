<?php
declare(strict_types=1);
require_once __DIR__.'/../system/ProjectDatabaseConfig.php';
require_once __DIR__.'/../system/ProjectPrivateFile.php';
require_once __DIR__.'/../system/CoreDatabaseRoles.php';

/** Privileged lifecycle operations stay separate from project runtime connections. */
final class ProjectDatabaseService
{
    private array $created=[];
    public function __construct(private PDO $admin, private array $runtime, private string $accountHost='%')
    {
        if(!preg_match('/^[a-zA-Z0-9_.:%-]+$/D',$accountHost))throw new InvalidArgumentException('Host de conta inválido.');
    }

    public static function fromConfig(#[SensitiveParameter] array $config): self
    {
        $runtime=$config['project_db']??[];$admin=$config['project_provisioner']??null;
        if(is_array($admin)&&is_string($admin['credentials_file']??null))$admin=CoreDatabaseRoles::privateConfig($admin['credentials_file']);
        if(!is_array($admin)&&!empty($runtime['admin_user']))$admin=['host'=>$runtime['admin_host']??$runtime['host'],'user'=>$runtime['admin_user'],'pass'=>$runtime['admin_pass']??'', 'charset'=>$runtime['admin_charset']??'utf8mb4'];
        if(!is_array($admin)){
            if(!empty($config['database_roles']['enabled']))throw new RuntimeException('Provisionador separado obrigatório.');
            $environment=$config['app']['environment']??'';
            $canonicalHost=strtolower((string)parse_url($config['app_url']??'',PHP_URL_HOST));
            $local=in_array($environment,['local','development','laboratory'],true)||($environment===''&&in_array($canonicalHost,['localhost','127.0.0.1','[::1]'],true));
            if(!$local)throw new RuntimeException('Configure project_provisioner antes de criar ou migrar projetos.');
            $admin=$config['db']; // Local compatibility only; never a production fallback.
        }
        foreach(['host','user','pass']as$key)if(!is_string($admin[$key]??null))throw new RuntimeException('Provisionador não configurado.');
        if($admin['user']==='')throw new RuntimeException('Configure o usuário do provisionador.');
        if(!preg_match('/^[a-zA-Z0-9_.:\[\]-]+$/D',$admin['host'])||($runtime['host']??null)!==$admin['host'])throw new RuntimeException('Provisionador e projetos devem usar o mesmo servidor configurado.');
        return new self(new PDO('mysql:host='.$admin['host'].';charset=utf8mb4',$admin['user'],$admin['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]),$runtime,(string)($config['project_provisioner']['account_host']??'%'));
    }

    public static function connect(#[SensitiveParameter] array $db,bool $withoutDatabase=false): PDO
    {
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$db['name']??'')||!preg_match('/^[a-zA-Z0-9_.:\[\]-]+$/D',$db['host']??'')||!preg_match('/^[a-zA-Z0-9_]+$/D',$db['charset']??'utf8mb4'))throw new RuntimeException('Conexão do projeto inválida.');
        return new PDO('mysql:host='.$db['host'].($withoutDatabase?'':';dbname='.$db['name']).';charset='.($db['charset']??'utf8mb4'),$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
    }

    private static function database(string $name): string
    {
        if(!preg_match('/^project_[a-zA-Z0-9_]{1,64}$/D',$name)||strlen($name)>64)throw new InvalidArgumentException('Banco fora do padrão gerenciado.');
        return '`'.$name.'`';
    }

    public function exists(string $name): bool
    {
        self::database($name);$stmt=$this->admin->prepare('SELECT 1 FROM information_schema.schemata WHERE schema_name=?');$stmt->execute([$name]);return (bool)$stmt->fetchColumn();
    }

    public function createDatabase(string $name): void { $this->admin->exec('CREATE DATABASE '.self::database($name).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); }
    public function dropDatabase(string $name): void { $this->admin->exec('DROP DATABASE IF EXISTS '.self::database($name)); }

    public function remove(string $name,#[SensitiveParameter] ?array $credentials=null,#[SensitiveParameter] ?array $bridge=null): void
    {
        $owned=$credentials&&$credentials['name']===$name&&$credentials['host']===$this->runtime['host']&&self::isolated($credentials);
        $bridgeOwned=$bridge&&$this->bridgeOwned($bridge,$name);
        $this->dropDatabase($name);
        if($owned)$this->admin->exec('DROP USER IF EXISTS '.$this->admin->quote($credentials['user']).'@'.$this->admin->quote($this->accountHost));
        if($bridgeOwned)$this->admin->exec('DROP USER IF EXISTS '.$this->admin->quote($bridge['user']).'@'.$this->admin->quote($this->accountHost));
    }

    private function bridgeOwned(#[SensitiveParameter] array $bridge,string $database): bool
    {
        if(!preg_match('/^mpw_b_[a-f0-9]{20}$/D',$bridge['user']??'')||($bridge['host']??null)!==$this->runtime['host'])throw new RuntimeException('Conta de integração exige revisão.');
        $found=false;$allowed=array_merge(CoreDatabaseRoles::BRIDGE_READ,array_keys(CoreDatabaseRoles::BRIDGE_WRITE));
        foreach(CoreDatabaseRoles::connect($bridge)->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN)as$grant){
            if(!preg_match('/^GRANT (.+) ON (.+) TO /',$grant,$m)||str_contains($grant,'WITH GRANT OPTION'))throw new RuntimeException('Integração possui privilégios inesperados.');
            if($m[1]==='USAGE'&&$m[2]==='*.*')continue;
            if($m[2]==='`'.$database.'`.`project_users`'){$found=true;continue;}
            $ok=false;foreach($allowed as$table)if($m[2]==='`'.$bridge['name'].'`.`'.$table.'`')$ok=true;
            if(!$ok)throw new RuntimeException('Integração pertence a outro escopo.');
        }
        if(!$found)throw new RuntimeException('Vínculo da integração não confirmado.');return true;
    }

    public function createAccount(string $database): array
    {
        self::database($database);
        $user='mpw_p_'.bin2hex(random_bytes(10));$pass=bin2hex(random_bytes(32));
        $account=$this->admin->quote($user).'@'.$this->admin->quote($this->accountHost);
        // CREATE USER without IF NOT EXISTS: never reset another application's account.
        $this->admin->exec('CREATE USER '.$account.' IDENTIFIED BY '.$this->admin->quote($pass));
        $this->created[$user]=true;
        try{
            $partial=(bool)$this->admin->query('SELECT @@partial_revokes')->fetchColumn();
            $grantName=$partial?$database:str_replace('_','\\_',$database);
            $this->admin->exec('GRANT ALL PRIVILEGES ON `'.$grantName.'`.* TO '.$account);
            return ['host'=>$this->runtime['host'],'name'=>$database,'user'=>$user,'pass'=>$pass,'charset'=>$this->runtime['charset']??'utf8mb4'];
        }catch(Throwable $e){$this->discard($user);throw new RuntimeException('Não foi possível conceder acesso exclusivo ao projeto.');}
    }

    public function discard(string $user): void
    {
        if(!isset($this->created[$user]))throw new LogicException('Conta não criada nesta operação.');
        $this->admin->exec('DROP USER IF EXISTS '.$this->admin->quote($user).'@'.$this->admin->quote($this->accountHost));unset($this->created[$user]);
    }

    public function createBridge(string $coreDatabase,string $projectDatabase): array
    {
        self::database($projectDatabase);
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$coreDatabase))throw new RuntimeException('Core inválido.');
        $user='mpw_b_'.bin2hex(random_bytes(10));$pass=bin2hex(random_bytes(32));
        $account=$this->admin->quote($user).'@'.$this->admin->quote($this->accountHost);
        $this->admin->exec('CREATE USER '.$account.' IDENTIFIED BY '.$this->admin->quote($pass));$this->created[$user]=true;
        try{
            foreach(CoreDatabaseRoles::BRIDGE_READ as$table)$this->admin->exec('GRANT SELECT ON `'.$coreDatabase.'`.`'.$table.'` TO '.$account);
            foreach(CoreDatabaseRoles::BRIDGE_WRITE as$table=>$privileges)$this->admin->exec('GRANT '.$privileges.' ON `'.$coreDatabase.'`.`'.$table.'` TO '.$account);
            $this->admin->exec('GRANT SELECT,INSERT,UPDATE ON `'.$projectDatabase.'`.project_users TO '.$account);
            return ['host'=>$this->runtime['host'],'name'=>$coreDatabase,'user'=>$user,'pass'=>$pass,'charset'=>'utf8mb4'];
        }catch(Throwable $e){$this->discard($user);throw new RuntimeException('Integração restrita não pôde ser preparada.');}
    }

    public function installBridge(string $path,string $coreDatabase,string $projectDatabase): ?array
    {
        $file=$path.'/app/config/core_bridge.php';
        if(is_file($file)){
            $existing=CoreDatabaseRoles::privateConfig($file);
            if($existing['name']!==$coreDatabase||$existing['host']!==$this->runtime['host']||!preg_match('/^mpw_b_[a-f0-9]{20}$/D',$existing['user']))throw new RuntimeException('Integração existente exige revisão.');
            $this->bridgeOwned($existing,$projectDatabase);
            CoreDatabaseRoles::connect($existing)->query('SELECT 1 FROM projects LIMIT 0');return null;
        }
        $db=$this->createBridge($coreDatabase,$projectDatabase);
        try{ProjectPrivateFile::replace($file,"<?php\nreturn ".var_export($db,true).";\n");return $db;}
        catch(Throwable $e){$this->discard($db['user']);throw $e;}
    }

    public static function writeConfig(string $projectPath,#[SensitiveParameter] array $db): void
    {
        $directory=$projectPath.'/app/config';$file=$directory.'/database.php';
        if(!is_dir($projectPath.'/app')||is_link($projectPath)||is_link($projectPath.'/app')||is_link($directory)||is_link($file))throw new RuntimeException('Destino da configuração inválido.');
        if(!is_dir($directory)&&!mkdir($directory,0755,true))throw new RuntimeException('Diretório da configuração indisponível.');
        $text="<?php\ndeclare(strict_types=1);\nreturn ".var_export($db,true).";\n";
        ProjectDatabaseConfig::parse($text);
        ProjectPrivateFile::replace($file,$text);
    }

    public static function isolated(#[SensitiveParameter] array $db): bool
    {
        if(!preg_match('/^mpw_p_[a-f0-9]{20}$/D',$db['user']??''))return false;
        $connection=self::connect($db,true);$found=false;
        $partial=(bool)$connection->query('SELECT @@partial_revokes')->fetchColumn();
        $expectedScope='`'.($partial?$db['name']:str_replace('_','\\_',$db['name'])).'`.*';
        foreach($connection->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN)as$grant){
            if(!preg_match('/^GRANT (.+) ON (.+) TO /',$grant,$m)||str_contains($grant,'WITH GRANT OPTION'))return false;
            if($m[1]==='USAGE'&&$m[2]==='*.*')continue;
            if($m[2]!==$expectedScope)return false;
            $found=true;
        }
        return $found;
    }

    public function migrate(string $path,string $projectsRoot,string $database): bool
    {
        self::database($database);
        $file=$path.'/app/config/database.php';$old=ProjectDatabaseConfig::load($file,$projectsRoot);
        if($old['name']!==$database||$old['host']!==$this->runtime['host'])throw new RuntimeException('Configuração fora do banco esperado.');
        if(self::isolated($old))return false;
        $before=hash_file('sha256',$file);
        $new=$this->createAccount($database);$switched=false;
        try{
            $connection=self::connect($new);$connection->query('SELECT 1 FROM project_users LIMIT 0');
            if(!self::isolated($new))throw new RuntimeException('Privilégios da conta não são exclusivos.');
            if(!hash_equals((string)$before,(string)hash_file('sha256',$file)))throw new RuntimeException('Configuração alterada durante a migração.');
            self::writeConfig($path,$new);$switched=true;
            return true;
        }finally{if(!$switched)$this->discard($new['user']);}
    }
}
