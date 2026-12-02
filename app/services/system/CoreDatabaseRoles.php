<?php
declare(strict_types=1);
require_once __DIR__.'/ProjectDatabaseConfig.php';

final class CoreDatabaseRoles
{
    public const BRIDGE_READ=['bases','plans','plan_prices','base_plan_prices','plan_bases','base_module_prices','core_settings'];
    public const BRIDGE_WRITE=[
        'projects'=>'SELECT,UPDATE','project_access_tokens'=>'SELECT,UPDATE',
        'project_wallet_requests'=>'SELECT,INSERT,UPDATE','project_wallet_movements'=>'SELECT,INSERT,UPDATE',
        'plan_upgrade_requests'=>'SELECT,INSERT,UPDATE','project_logs'=>'SELECT,INSERT',
        'project_data_owners'=>'SELECT,INSERT,UPDATE','project_data_bindings'=>'SELECT,INSERT,UPDATE',
    ];

    public static function privateConfig(string $file): array
    {
        if(!is_file($file)||!is_readable($file)||is_link($file)||filesize($file)>16384)throw new RuntimeException('Credencial de serviço indisponível.');
        return ProjectDatabaseConfig::parse((string)file_get_contents($file));
    }

    public static function maintenance(array $config): array
    {
        if(PHP_SAPI!=='cli')throw new DomainException('Manutenção disponível somente por CLI.');
        $file=$config['database_roles']['maintenance_file']??null;
        if(!is_string($file)||$file===''){
            if(!empty($config['database_roles']['enabled']))throw new RuntimeException('Credencial de manutenção não configurada.');
            return $config['db']; // Compatibility before activation only.
        }
        if(!is_file($file)||fileowner($file)!==0||(fileperms($file)&0077)!==0)throw new RuntimeException('Arquivo administrativo exige proprietário e permissões privados.');
        return self::privateConfig($file);
    }

    public static function bridgeConfig(array $config,string $projectPath): array
    {
        if(empty($config['database_roles']['enabled']))return $config['db'];
        $real=realpath($projectPath);$root=realpath(dirname($projectPath));
        if(!$real||!$root||dirname($real)!==$root||basename($root)!=='projects'||is_link($projectPath))throw new RuntimeException('Projeto de integração inválido.');
        foreach(['app','app/config']as$part)if(is_link($projectPath.'/'.$part))throw new RuntimeException('Configuração simbólica recusada.');
        $db=self::privateConfig($projectPath.'/app/config/core_bridge.php');
        if($db['name']!==($config['db']['name']??null)||$db['host']!==($config['db']['host']??null))throw new RuntimeException('Destino de integração divergente.');
        return $db;
    }

    public static function connect(#[SensitiveParameter] array $db): PDO
    {
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$db['name']??'')||!preg_match('/^[a-zA-Z0-9_.:\[\]-]+$/D',$db['host']??''))throw new RuntimeException('Conexão de serviço inválida.');
        return new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    }
}
